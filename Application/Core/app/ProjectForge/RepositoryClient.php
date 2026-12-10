<?php

namespace App\ProjectForge;

use App\Auth\SessionContext;
use App\Identity\Authority;
use App\Models\User;
use Firebase\JWT\JWT;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class RepositoryClient
{
    private function origin(mixed $value): bool
    {
        $parts = is_string($value) && filter_var($value, FILTER_VALIDATE_URL)
            ? parse_url($value) : false;

        return is_array($parts) && ($parts['scheme'] ?? '') === 'https'
            && ! empty($parts['host'])
            && ! isset($parts['user'], $parts['pass'])
            && ! array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($parts))
            && in_array($parts['path'] ?? '', ['', '/'], true);
    }

    private function token(Request $request): string
    {
        abort_unless($request->hasSession() && $request->user() instanceof User, 401);

        return DB::transaction(function () use ($request) {
            $user = Authority::user($request->user()->getAuthIdentifier());
            $context = SessionContext::fromRequest($request);
            abort_unless($context->sessionId !== '' && $context->admitted($user), 401);
            abort_unless($user->projectforge_entitlement, 403);
            $now = now()->timestamp;
            $expires = min($now + 300, $context->startedAt + 43200, $context->lastSeenAt + 7200);

            return JWT::encode([
                'iss' => config('identity.issuer'),
                'aud' => 'projectforge-api',
                'sub' => $user->getAuthIdentifier(),
                'iat' => $now, 'nbf' => $now, 'exp' => $expires,
                'jti' => (string) Uuid::uuid7(),
                'scope' => ['repository:read'],
                'generation' => (int) $user->session_generation,
                'session' => hash('sha256', $context->sessionId),
            ], config('identity.private_key'), 'RS256');
        });
    }

    public function repositories(Request $request, int $limit = 25, ?string $cursor = null): array
    {
        return $this->page($request, $limit, $cursor);
    }

    public function files(Request $request, string $repository, string $revision, string $path = '', int $limit = 25, ?string $cursor = null): array
    {
        return $this->content($request, $repository, $revision, $path, $limit, $cursor, 'files');
    }

    public function history(Request $request, string $repository, string $revision, int $limit = 25, ?string $cursor = null): array
    {
        return $this->content($request, $repository, $revision, '', $limit, $cursor, 'history');
    }

    private function content(Request $request, string $repository, string $revision, string $path, int $limit, ?string $cursor, string $operation): array
    {
        abort_unless(Uuid::isValid($repository) && (string) Uuid::fromString($repository) === $repository, 404);
        abort_unless(preg_match('/\A(?:[a-fA-F0-9]{40}|[a-fA-F0-9]{64})\z/', $revision)
            && ContentProjection::path($path), 422);
        $context = ['repository' => $repository, 'operation' => $operation,
            'revision' => strtolower($revision), 'path' => $path, 'limit' => $limit];

        return $this->page($request, $limit, $cursor, 'repositories/'.$repository.'/'.$operation, $context);
    }

    private function page(Request $request, int $limit, ?string $cursor, string $endpoint = 'repositories', ?array $content = null): array
    {
        abort_unless($limit >= 1 && $limit <= 100
            && ($cursor === null || preg_match('/\A[\x21-\x7e]{1,2048}\z/', $cursor)), 422);
        $origin = config('forge_api.origin');
        $issuer = config('identity.issuer');
        $ca = config('forge_api.ca_file');
        abort_unless(config('forge_api.enabled') && config('identity.enabled')
            && $this->origin($origin) && ($this->origin($issuer) || (app()->environment('testing') && $issuer === 'http://identity-core:8000'))
            && strtolower(rtrim(parse_url($origin, PHP_URL_HOST), '.'))
                !== strtolower(rtrim(parse_url($issuer, PHP_URL_HOST), '.'))
            && is_string(config('identity.private_key')) && config('identity.private_key') !== ''
            && ($ca === null || (is_string($ca) && is_file($ca))), 503);

        // Sign outside the transport catch so local denials retain their status.
        $token = $this->token($request);
        try {
            $sink = new ResponseStream(Utils::streamFor(fopen('php://temp/maxmemory:1048576', 'w+')));
            $response = Http::withOptions([
                'connect_timeout' => 2, 'timeout' => 10,
                'allow_redirects' => false, 'verify' => $ca ?? true, 'sink' => $sink,
            ])->acceptJson()->withToken($token)->get(rtrim($origin, '/').'/api/v1/'.$endpoint,
                array_filter([
                    'limit' => $limit, 'cursor' => $cursor,
                    'revision' => $content['revision'] ?? null,
                    'path' => ($content['operation'] ?? null) === 'files' ? $content['path'] : null,
                ], fn ($v) => $v !== null));
        } catch (Throwable) {
            throw new HttpException(503, 'ProjectForge is unavailable.');
        }

        $status = $response->status();
        if (in_array($status, [401, 403, 404, 409, 422, 429], true)) {
            throw new HttpException($status, 'ProjectForge could not complete the request.');
        }
        try {
            $body = $response->body();
            if ($status !== 200 || strlen($body) > 8388608
                || strtolower(trim(explode(';', $response->header('Content-Type'))[0])) !== 'application/json') {
                throw new \RuntimeException;
            }
            $data = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($data) || count($data) !== 2
                || array_diff(array_keys($data), ['data', 'nextCursor']) !== []
                || ! is_array($data['data'])
                || ! ($data['nextCursor'] === null
                    || (is_string($data['nextCursor']) && preg_match('/\A[\x21-\x7e]{1,2048}\z/', $data['nextCursor'])))) {
                throw new \RuntimeException;
            }
            if ($content !== null) {
                app(ContentProjection::class)->validate(
                    ['data' => $data['data'], 'position' => null],
                    $content['repository'],
                    ['operation' => $content['operation'], 'revision' => $content['revision'],
                        'path' => $content['path'], 'limit' => $limit]
                );
                $entries = $data['data'][$content['operation'] === 'files' ? 'entries' : 'commits'];
                if ($data['nextCursor'] !== null && ($entries === []
                    || ($content['operation'] === 'files' && $data['data']['kind'] === 'file'))) {
                    throw new \RuntimeException;
                }

                return $data;
            }
            if (! array_is_list($data['data']) || count($data['data']) > $limit) {
                throw new \RuntimeException;
            }
            $previous = null;
            foreach ($data['data'] as $row) {
                if (! is_array($row) || count($row) !== 2
                    || array_diff(array_keys($row), ['id', 'displayName']) !== []
                    || ! is_string($row['id']) || ! Uuid::isValid($row['id'])
                    || (string) Uuid::fromString($row['id']) !== $row['id']
                    || ! is_string($row['displayName']) || ! mb_check_encoding($row['displayName'], 'UTF-8')
                    || mb_strlen($row['displayName']) < 1 || mb_strlen($row['displayName']) > 255
                    || ($previous !== null && strcmp($previous, $row['id']) >= 0)) {
                    throw new \RuntimeException;
                }
                $previous = $row['id'];
            }
            if ($data['nextCursor'] !== null && $data['data'] === []) {
                throw new \RuntimeException;
            }

            return $data;
        } catch (Throwable) {
            throw new HttpException(503, 'ProjectForge returned an unavailable result.');
        }
    }
}
