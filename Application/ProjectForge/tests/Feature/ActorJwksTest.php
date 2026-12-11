<?php

namespace Tests\Feature;

use App\Identity\ActorJwks;
use App\Identity\CoreIdentity;
use Firebase\JWT\JWT;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ActorJwksTest extends TestCase
{
    private function pair(string $kid): array
    {
        $handle = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($handle, $private);
        $rsa = openssl_pkey_get_details($handle)['rsa'];
        $b64 = fn ($bytes) => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');

        return [$private, ['kty' => 'RSA', 'use' => 'sig', 'alg' => 'RS256', 'kid' => $kid, 'n' => $b64($rsa['n']), 'e' => $b64($rsa['e'])]];
    }

    private function claims(array $overrides = []): array
    {
        $now = time();

        return [...['iss' => 'https://core.invalid', 'aud' => 'projectforge-api', 'sub' => (string) Uuid::uuid7(),
            'iat' => $now, 'nbf' => $now, 'exp' => $now + 200, 'jti' => (string) Uuid::uuid7(),
            'scope' => ['repository:read'], 'generation' => 1, 'session' => str_repeat('a', 64)], ...$overrides];
    }

    private function receiver(array $responses): array
    {
        config(['identity.enabled' => true, 'identity.allow_static_test_key' => false,
            'identity.issuer' => 'https://core.invalid', 'identity.jwks_url' => 'https://core.invalid/.well-known/jwks.json',
            'identity.redirect' => 'https://forge.invalid/identity/callback',
            'identity.client_id' => '11111111-1111-4111-8111-111111111138', 'identity.status_secret' => str_repeat('s', 64)]);
        $handler = new MockHandler($responses);
        $this->app->instance(ActorJwks::class, new class($handler) extends ActorJwks
        {
            public function __construct(private MockHandler $handler) {}

            public function client(): Client
            {
                return new Client(['handler' => $this->handler, 'allow_redirects' => false]);
            }
        });

        return [app(CoreIdentity::class), $handler];
    }

    private function response(array $keys): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode(['keys' => $keys], JSON_THROW_ON_ERROR));
    }

    private function denied(callable $call, int $status): void
    {
        try {
            $call();
            $this->fail('Invalid actor/key context was accepted.');
        } catch (HttpException $error) {
            $this->assertSame($status, $error->getStatusCode());
        }
    }

    public function test_pinned_key_discovery_verifies_actor_identity_without_status_credentials(): void
    {
        [$private, $key] = $this->pair('active');
        [$receiver, $handler] = $this->receiver([$this->response([$key])]);
        $claims = $this->claims();
        $verified = $receiver->claims(JWT::encode($claims, $private, 'RS256', 'active'), 'repository:read');
        $this->assertSame($claims['sub'], $verified->sub);
        $this->assertSame('https://core.invalid/.well-known/jwks.json', (string) $handler->getLastRequest()->getUri());
        $this->assertFalse($handler->getLastRequest()->hasHeader('Authorization'));
    }

    public function test_rotation_accepts_overlap_but_rejects_retired_or_post_retirement_signing(): void
    {
        [$oldPrivate, $old] = $this->pair('old');
        [$newPrivate, $new] = $this->pair('new');
        $retired = time() - 20;
        $old['rf_retired_at'] = $retired;
        [$receiver] = $this->receiver([$this->response([$old, $new]), $this->response([$old, $new]), $this->response([$old, $new])]);
        $oldToken = JWT::encode($this->claims(['iat' => $retired - 10, 'nbf' => $retired - 10, 'exp' => time() + 100]), $oldPrivate, 'RS256', 'old');
        $this->assertSame('projectforge-api', $receiver->claims($oldToken, 'repository:read')->aud);
        $this->assertSame('projectforge-api', $receiver->claims(JWT::encode($this->claims(), $newPrivate, 'RS256', 'new'), 'repository:read')->aud);
        $this->denied(fn () => $receiver->claims(JWT::encode($this->claims(), $oldPrivate, 'RS256', 'old'), 'repository:read'), 401);
        $old['rf_retired_at'] = time() - 301;
        [$receiver] = $this->receiver([$this->response([$old, $new])]);
        $this->denied(fn () => $receiver->claims($oldToken, 'repository:read'), 401);
    }

    public function test_unknown_kid_wrong_signature_and_token_selected_url_are_denied(): void
    {
        [$private, $key] = $this->pair('active');
        [$wrong] = $this->pair('wrong');
        [$receiver, $handler] = $this->receiver([$this->response([$key]), $this->response([$key])]);
        $this->denied(fn () => $receiver->claims(JWT::encode($this->claims(), $private, 'RS256', 'unknown'), 'repository:read'), 401);
        $this->denied(fn () => $receiver->claims(JWT::encode($this->claims(), $wrong, 'RS256', 'active'), 'repository:read'), 401);
        $this->denied(fn () => $receiver->claims(JWT::encode($this->claims(), $private, 'RS256', 'active', ['jku' => 'https://untrusted.invalid/keys']), 'repository:read'), 401);
        $this->assertCount(0, $handler);
    }

    public function test_lookup_failure_does_not_use_a_previous_positive_result(): void
    {
        [$private, $key] = $this->pair('active');
        [$receiver, $handler] = $this->receiver([$this->response([$key]), new Response(503)]);
        $token = JWT::encode($this->claims(), $private, 'RS256', 'active');
        $this->assertSame('projectforge-api', $receiver->claims($token, 'repository:read')->aud);
        $this->denied(fn () => $receiver->claims($token, 'repository:read'), 503);
        $this->assertCount(0, $handler);
    }

    public function test_ambiguous_oversized_and_unpinned_sources_fail_closed(): void
    {
        [$private, $key] = $this->pair('active');
        $token = JWT::encode($this->claims(), $private, 'RS256', 'active');
        foreach ([
            $this->response([$key, $key]),
            new Response(200, ['Content-Type' => 'application/json'], str_repeat(' ', 65537)),
            new Response(200, ['Content-Type' => 'application/json'], '{"keys":[],"keys":[]}'),
        ] as $response) {
            [$receiver] = $this->receiver([$response]);
            $this->denied(fn () => $receiver->claims($token, 'repository:read'), 503);
        }
        [$receiver, $handler] = $this->receiver([$this->response([$key])]);
        config(['identity.jwks_url' => 'https://untrusted.invalid/.well-known/jwks.json']);
        $this->denied(fn () => $receiver->claims($token, 'repository:read'), 503);
        $this->assertCount(1, $handler);
    }

    public function test_static_test_mode_is_unavailable_in_production_environment(): void
    {
        [$private, $key] = $this->pair('active');
        [$receiver] = $this->receiver([$this->response([$key])]);
        config(['identity.allow_static_test_key' => true, 'identity.jwks_url' => '']);
        $this->app->detectEnvironment(fn () => 'production');
        try {
            $this->denied(fn () => $receiver->claims(JWT::encode($this->claims(), $private, 'RS256', 'active'), 'repository:read'), 503);
        } finally {
            $this->app->detectEnvironment(fn () => 'testing');
        }
    }
}
