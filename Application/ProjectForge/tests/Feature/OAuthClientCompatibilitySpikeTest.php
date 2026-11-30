<?php

namespace Tests\Feature;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use League\OAuth2\Client\Provider\GenericProvider;
use Tests\TestCase;

/** Client construction/serialization probes; mocked HTTP is not an SSO pass. */
class OAuthClientCompatibilitySpikeTest extends TestCase
{
    private function provider(array $collaborators = []): GenericProvider
    {
        return new GenericProvider(['clientId' => 'synthetic-client', 'redirectUri' => 'https://forge.invalid/identity/callback',
            'urlAuthorize' => 'https://core.invalid/oauth/authorize', 'urlAccessToken' => 'https://core.invalid/oauth/token',
            'urlResourceOwnerDetails' => 'https://core.invalid/identity/user-info',
            'pkceMethod' => GenericProvider::PKCE_METHOD_S256, 'scopeSeparator' => ' '], $collaborators);
    }

    public function test_generic_provider_generates_independent_state_and_s256_pkce_with_pinned_urls(): void
    {
        $first = $this->provider();
        $url = $first->getAuthorizationUrl(['scope' => ['forge:identity']]);
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('core.invalid', parse_url($url, PHP_URL_HOST));
        $this->assertSame('/oauth/authorize', parse_url($url, PHP_URL_PATH));
        $this->assertSame('code', $query['response_type']);
        $this->assertSame('https://forge.invalid/identity/callback', $query['redirect_uri']);
        $this->assertSame('forge:identity', $query['scope']);
        $this->assertSame($first->getState(), $query['state']);
        $this->assertGreaterThanOrEqual(32, strlen($query['state']));
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertSame(rtrim(strtr(base64_encode(hash('sha256', $first->getPkceCode(), true)), '+/', '-_'), '='), $query['code_challenge']);
        $second = $this->provider();
        $second->getAuthorizationUrl();
        $this->assertNotSame($first->getState(), $second->getState());
        $this->assertNotSame($first->getPkceCode(), $second->getPkceCode());
    }

    public function test_restored_verifier_is_serialized_server_side_without_enabling_a_callback(): void
    {
        $captured = null;
        $handler = new MockHandler([function ($request) use (&$captured) {
            $captured = $request;

            return new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'access_token' => 'synthetic-not-an-identity', 'token_type' => 'Bearer', 'expires_in' => 300,
            ], JSON_THROW_ON_ERROR));
        }]);
        $provider = $this->provider(['httpClient' => new Client(['handler' => $handler])]);
        $verifier = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
        $provider->setPkceCode($verifier);
        $provider->getAccessToken('authorization_code', ['code' => 'synthetic-code']);
        parse_str((string) $captured->getBody(), $body);
        $this->assertSame('https://core.invalid/oauth/token', (string) $captured->getUri());
        $this->assertSame($verifier, $body['code_verifier']);
        $this->assertSame('synthetic-code', $body['code']);
        $this->assertSame('https://forge.invalid/identity/callback', $body['redirect_uri']);
        $this->get('/identity/callback?state=forged&code=synthetic-code')->assertNotFound();
        $this->get('/oauth/callback?state=forged&code=synthetic-code')->assertNotFound();
    }
}
