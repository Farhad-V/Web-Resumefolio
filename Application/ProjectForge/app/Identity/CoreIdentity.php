<?php

namespace App\Identity;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\CurlHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use League\OAuth2\Client\Provider\GenericProvider;
use Ramsey\Uuid\Uuid;
use Throwable;

class CoreIdentity
{
    private function staticTestKey(): bool
    {
        return app()->environment('testing') && config('identity.allow_static_test_key') === true
            && config('identity.jwks_url') === '';
    }

    public function settings(): void
    {
        abort_unless(extension_loaded('curl'), 503);
        foreach (['issuer', 'redirect'] as $name) {
            $url = config('identity.'.$name);
            $valid = is_string($url) && filter_var($url, FILTER_VALIDATE_URL) && ! parse_url($url, PHP_URL_USER) && ! parse_url($url, PHP_URL_QUERY) && ! parse_url($url, PHP_URL_FRAGMENT);
            $fixture = app()->environment('testing') && in_array(parse_url($url, PHP_URL_HOST), ['identity-core', 'identity-forge'], true);
            abort_unless($valid && (parse_url($url, PHP_URL_SCHEME) === 'https' || $fixture || LocalIdentity::enabled()), 503);
        }
        abort_unless(Uuid::isValid(config('identity.client_id')) && strlen(config('identity.status_secret')) >= 32 && ($this->staticTestKey() ? config('identity.public_key') !== ''
                : config('identity.jwks_url') === rtrim(config('identity.issuer'), '/').'/.well-known/jwks.json'), 503);
    }

    public function client(): Client
    {
        $local = LocalIdentity::enabled();
        $stack = HandlerStack::create($local ? new CurlHandler : null);
        $stack->push(function ($handler) {
            return function ($request, $options) use ($handler) {
                $options['sink'] = new BoundedResponseStream(Utils::streamFor(''));

                return $handler($request, $options);
            };
        });
        $stack->push(Middleware::mapResponse(function ($response) {
            $body = Utils::copyToString($response->getBody(), 65537);
            $status = $response->getStatusCode();
            if (($status !== 200 && ($status < 400 || $status > 499)) || strlen($body) > 65536 || ! $response->getBody()->eof()
                || ! str_starts_with(strtolower($response->getHeaderLine('Content-Type')), 'application/json')) {
                throw new \RuntimeException('Invalid identity response.');
            }

            return new Response($status, ['Content-Type' => 'application/json'], $body);
        }));

        // Keep the browser-visible issuer identical to the validated token issuer.
        // Only the local backchannel connects via the private Compose peer network.
        $options = $local ? ['proxy' => '', 'curl' => [CURLOPT_CONNECT_TO => ['127.0.0.1:8180:core:8000']]] : [];

        return new Client(['handler' => $stack, 'connect_timeout' => 2, 'timeout' => 2, 'allow_redirects' => false, 'http_errors' => true, ...$options]);
    }

    public function provider(): GenericProvider
    {
        $this->settings();
        $issuer = config('identity.issuer');

        return new GenericProvider(['clientId' => config('identity.client_id'), 'redirectUri' => config('identity.redirect'),
            'urlAuthorize' => $issuer.'/identity/authorize', 'urlAccessToken' => $issuer.'/api/identity/token',
            'urlResourceOwnerDetails' => $issuer.'/api/identity/user-info', 'responseResourceOwnerId' => 'userId',
            'pkceMethod' => GenericProvider::PKCE_METHOD_S256, 'scopeSeparator' => ' '], ['httpClient' => $this->client()]);
    }

    private function identity(array $data, string $subject): void
    {
        abort_unless(count($data) === 3 && array_diff(array_keys($data), ['userId', 'active', 'entitled']) === [] && $data['userId'] === $subject
            && is_bool($data['active']) && is_bool($data['entitled']), 503);
        abort_unless($data['active'] && $data['entitled'], 403);
    }

    public function userInfo(string $token, ?string $expected = null): string
    {
        $this->settings();
        try {
            $response = $this->client()->get(config('identity.issuer').'/api/identity/user-info', ['headers' => ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']]);
            $data = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            abort(503, 'Identity authority unavailable.');
        }
        abort_unless(is_array($data) && is_string($data['userId'] ?? null) && Uuid::isValid($data['userId'])
            && (string) Uuid::fromString($data['userId']) === $data['userId'], 503);
        $this->identity($data, $expected ?? $data['userId']);

        return $data['userId'];
    }

    public function claims(string $token, string $scope = 'identity:inspect'): object
    {
        $this->settings();
        abort_unless(strlen($token) <= 8192, 401);
        if ($this->staticTestKey()) {
            try {
                $c = JWT::decode($token, new Key(config('identity.public_key'), 'RS256'));
            } catch (Throwable) {
                abort(401, 'Invalid actor identity.');
            }
        } else {
            $c = app(ActorJwks::class)->decode($token);
        }
        abort_unless(($c->iss ?? null) === config('identity.issuer') && ($c->aud ?? null) === 'projectforge-api'
            && is_string($c->sub ?? null) && Uuid::isValid($c->sub) && (string) Uuid::fromString($c->sub) === $c->sub
            && is_int($c->iat ?? null) && is_int($c->nbf ?? null) && is_int($c->exp ?? null)
            && $c->iat <= time() && $c->nbf <= $c->exp && $c->exp > $c->iat && $c->exp - $c->iat <= 300
            && is_int($c->generation ?? null) && $c->generation > 0 && $c->generation <= 9007199254740991
            && is_string($c->session ?? null) && preg_match('/\A[a-f0-9]{64}\z/', $c->session)
            && is_string($c->jti ?? null) && Uuid::isValid($c->jti), 401);
        abort_unless(in_array($scope, ['identity:inspect', 'repository:read', 'issue:read', 'issue:write'], true) && ($c->scope ?? null) === [$scope], 403);

        return $c;
    }

    public function status(object $claims): void
    {
        $this->settings();
        try {
            $response = $this->client()->get(config('identity.issuer').'/api/identity/status/'.$claims->sub, [
                'headers' => ['Authorization' => 'Bearer '.config('identity.status_secret'), 'Accept' => 'application/json'],
                'query' => ['generation' => $claims->generation, 'session' => $claims->session]]);
            $data = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            abort(503, 'Identity authority unavailable.');
        }
        abort_unless(is_array($data), 503);
        $this->identity($data, $claims->sub);
    }

    public function issuanceContext(string $access, string $subject): object
    {
        $this->settings();
        try {
            $response = $this->client()->post(config('identity.issuer').'/api/identity/actor-token', [
                'headers' => ['Authorization' => 'Bearer '.$access, 'Accept' => 'application/json'], 'json' => ['scope' => 'identity:inspect']]);
            $data = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            abort(503, 'Identity authority unavailable.');
        }
        abort_unless(is_array($data) && is_string($data['token'] ?? null), 503);
        $claims = $this->claims($data['token']);
        abort_unless($claims->sub === $subject, 503);

        return $claims;
    }

    public function accountStatus(string $subject, int $generation): void
    {
        $this->settings();
        try {
            $response = $this->client()->get(config('identity.issuer').'/api/identity/account-status/'.$subject, [
                'headers' => ['Authorization' => 'Bearer '.config('identity.status_secret'), 'Accept' => 'application/json'],
                'query' => ['generation' => $generation]]);
            $data = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            abort(503, 'Identity authority unavailable.');
        }
        abort_unless(is_array($data), 503);
        $this->identity($data, $subject);
    }
}
