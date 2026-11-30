<?php

namespace Tests\Feature;

use App\Identity\CoreIdentity;
use Firebase\JWT\JWT;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ActorIdentityTest extends TestCase
{
    private string $private = '';

    private array $claims;

    protected function setUp(): void
    {
        parent::setUp();
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $this->private);
        config(['identity.issuer' => 'https://core.invalid', 'identity.redirect' => 'https://forge.invalid/identity/callback',
            'identity.client_id' => '11111111-1111-4111-8111-111111111138', 'identity.public_key' => openssl_pkey_get_details($key)['key'],
            'identity.status_secret' => str_repeat('s', 64)]);
        $now = time();
        $this->claims = ['iss' => 'https://core.invalid', 'aud' => 'projectforge-api', 'sub' => '11111111-1111-4111-8111-111111111111',
            'iat' => $now, 'nbf' => $now, 'exp' => $now + 300, 'jti' => '22222222-2222-4222-8222-222222222222',
            'scope' => ['identity:inspect'], 'generation' => 1, 'session' => str_repeat('a', 64)];
    }

    public function test_bounded_actor_identity_is_accepted_without_implying_a_repository_grant(): void
    {
        $claims = app(CoreIdentity::class)->claims(JWT::encode($this->claims, $this->private, 'RS256'));
        $this->assertSame($this->claims['sub'], $claims->sub);
        $this->assertSame(['identity:inspect'], $claims->scope);
    }

    public function test_invalid_claims_and_missing_fields_are_denied(): void
    {
        $now = time();
        foreach ([
            ['iss' => 'https://other.invalid'], ['aud' => 'core-userinfo'], ['sub' => 'not-a-uuid'],
            ['exp' => $now + 301], ['iat' => $now - 400, 'nbf' => $now - 400, 'exp' => $now - 1],
            ['iat' => $now + 20, 'nbf' => $now + 20], ['generation' => '1'], ['session' => 'native-session-identifier'],
            ['scope' => ['*']], ['scope' => ['identity:inspect', 'repository:write']],
        ] as $override) {
            $this->denied([...$this->claims, ...$override]);
        }
        foreach (array_keys($this->claims) as $field) {
            $claims = $this->claims;
            unset($claims[$field]);
            $this->denied($claims);
        }
        try {
            app(CoreIdentity::class)->claims(JWT::encode($this->claims, config('identity.public_key'), 'HS256'));
            $this->fail('Algorithm confusion must be denied.');
        } catch (HttpException $e) {
            $this->assertSame(401, $e->getStatusCode());
        }
    }

    private function denied(array $claims): void
    {
        try {
            app(CoreIdentity::class)->claims(JWT::encode($claims, $this->private, 'RS256'));
            $this->fail('A malformed or excessive actor identity cannot be admitted.');
        } catch (HttpException $e) {
            $this->assertContains($e->getStatusCode(), [401, 403]);
        }
    }
}
