<?php

namespace App\Services;

use App\Api\ApiProblem;
use App\Api\ReadRpcStream;
use App\Models\IdentityActor;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Throwable;

class RepositoryReadClient
{
    public function client(): Client
    {
        $ca = config('repository_read.ca_file');
        if ($ca !== null && (! is_string($ca) || ! is_file($ca))) {
            throw new ApiProblem(503, 'dependency_unavailable');
        }

        return new Client(['connect_timeout' => 2, 'timeout' => 10, 'allow_redirects' => false, 'http_errors' => false, 'verify' => $ca ?? true]);
    }

    public function read(IdentityActor $actor, string $repository, array $parameters, ?array $position): array
    {
        if (array_keys($parameters) !== ['operation', 'revision', 'path', 'limit']) {
            throw new ApiProblem(503, 'dependency_unavailable');
        }
        $url = config('repository_read.url');
        $key = config('git_broker.signing_key');
        if (! config('repository_read.enabled') || ! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https'
            || parse_url($url, PHP_URL_USER) || parse_url($url, PHP_URL_QUERY) || parse_url($url, PHP_URL_FRAGMENT) || parse_url($url, PHP_URL_PATH) !== '/api/read'
            || ! is_string($key) || ! preg_match('/\A[a-f0-9]{64}\z/', $key)) {
            throw new ApiProblem(503, 'dependency_unavailable');
        }
        $store = DB::table('git_native_stores')->where('repository_id', Uuid::fromString($repository)->getBytes())->first();
        if (! $store || ! $store->enabled) {
            throw new ApiProblem(503, 'dependency_unavailable');
        }
        $job = ['v' => 1, 'kind' => 'repository-read', 'operationId' => (string) Uuid::uuid7(), 'actorId' => (string) Uuid::fromBytes($actor->id),
            'repositoryId' => $repository, 'filesystemUuid' => (string) Uuid::fromBytes($store->filesystem_uuid), 'epoch' => (string) Uuid::fromBytes($store->epoch),
            'projectId' => (int) $store->project_id, 'expiresAt' => now()->addSeconds(30)->timestamp, 'nonce' => bin2hex(random_bytes(32)), ...$parameters, 'position' => $position];
        $raw = json_encode($job, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        if (strlen($raw) > 16777216) {
            throw new ApiProblem(409, 'cursor_unavailable');
        }
        try {
            $sink = new ReadRpcStream(Utils::streamFor(fopen('php://temp/maxmemory:1048576', 'w+')));
            $response = $this->client()->post($url, ['headers' => ['Content-Type' => 'application/json', 'Accept' => 'application/json',
                'X-Forge-Read-Signature' => hash_hmac('sha256', $raw, hash_hmac('sha256', 'projectforge-api-read-v1', $key, true))], 'body' => $raw, 'sink' => $sink]);
            if ($response->getStatusCode() !== 200 || ! str_starts_with(strtolower($response->getHeaderLine('Content-Type')), 'application/json')) {
                throw new \RuntimeException;
            }
            $body = Utils::copyToString($response->getBody(), 16777217);
            if (strlen($body) > 16777216 || ! $response->getBody()->eof()) {
                throw new \RuntimeException;
            }
            $value = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new ApiProblem(503, 'dependency_unavailable');
        }
        if (is_array($value) && array_keys($value) === ['error'] && is_array($value['error']) && array_keys($value['error']) === ['status', 'code']) {
            $allowed = [404 => ['resource_not_found'], 409 => ['cursor_unavailable'], 422 => ['validation_failed', 'unsupported_path', 'invalid_cursor', 'representation_too_large'],
                429 => ['rate_limited'], 503 => ['dependency_unavailable']];
            if (is_int($value['error']['status']) && in_array($value['error']['code'], $allowed[$value['error']['status']] ?? [], true)) {
                throw new ApiProblem($value['error']['status'], $value['error']['code']);
            }
        }

        return app(RepositoryReadProjection::class)->validate($value, $repository, $parameters);
    }
}
