<?php

namespace Tests\Feature;

use App\Identity\ActorKeys;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ActorKeysTest extends TestCase
{
    use DatabaseTransactions;

    private function pair(): array
    {
        $handle = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($handle, $private);

        return [$private, openssl_pkey_get_details($handle)['key']];
    }

    private function ring(string $kid, string $private, array $keys): void
    {
        config(['identity.enabled' => true, 'actor_keys.kid' => $kid,
            'actor_keys.private_key' => $private,
            'actor_keys.public_manifest' => json_encode(['keys' => $keys], JSON_THROW_ON_ERROR)]);
    }

    private function claims(): array
    {
        $now = now()->timestamp;

        return ['iss' => 'https://core.invalid', 'aud' => 'projectforge-api',
            'iat' => $now, 'nbf' => $now, 'exp' => $now + 299,
            'scope' => ['repository:read']];
    }

    public function test_actor_signature_identifies_the_matching_public_key_without_changing_oauth_keys(): void
    {
        [$private, $public] = $this->pair();
        config(['identity.private_key' => 'unchanged-oauth-key']);
        $this->ring('actor-a', $private, [['kid' => 'actor-a', 'pem' => $public, 'retiredAt' => null]]);
        $service = app(ActorKeys::class);
        $jwt = $service->sign($this->claims());
        $header = json_decode(base64_decode(strtr(explode('.', $jwt)[0], '-_', '+/')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('actor-a', $header['kid']);
        $this->assertSame('RS256', $header['alg']);
        $this->assertSame(['repository:read'], JWT::decode($jwt, JWK::parseKeySet($service->publicKeys()))->scope);
        $this->assertSame('unchanged-oauth-key', config('identity.private_key'));
    }

    public function test_rotated_key_overlap_is_bounded_and_current_key_signs_new_tokens(): void
    {
        $this->freezeTime();
        try {
            [$oldPrivate, $oldPublic] = $this->pair();
            [$newPrivate, $newPublic] = $this->pair();
            $this->ring('old', $oldPrivate, [['kid' => 'old', 'pem' => $oldPublic, 'retiredAt' => null]]);
            $service = app(ActorKeys::class);
            $oldToken = $service->sign($this->claims());
            $retired = now()->timestamp;
            $this->ring('new', $newPrivate, [
                ['kid' => 'old', 'pem' => $oldPublic, 'retiredAt' => $retired],
                ['kid' => 'new', 'pem' => $newPublic, 'retiredAt' => null],
            ]);
            $jwks = $service->publicKeys();
            $this->assertSame(['old', 'new'], array_column($jwks['keys'], 'kid'));
            $this->assertSame($retired, $jwks['keys'][0]['rf_retired_at']);
            $this->assertSame('projectforge-api', JWT::decode($oldToken, JWK::parseKeySet($jwks))->aud);
            $newToken = $service->sign($this->claims());
            $header = json_decode(base64_decode(strtr(explode('.', $newToken)[0], '-_', '+/')), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('new', $header['kid']);
            $this->travel(300)->seconds();
            $this->assertSame(['new'], array_column($service->publicKeys()['keys'], 'kid'));
        } finally {
            $this->travelBack();
        }
    }

    public function test_mismatched_private_key_cannot_sign(): void
    {
        [, $public] = $this->pair();
        [$wrongPrivate] = $this->pair();
        $this->ring('active', $wrongPrivate, [['kid' => 'active', 'pem' => $public, 'retiredAt' => null]]);
        $this->expectException(HttpException::class);
        app(ActorKeys::class)->sign($this->claims());
    }

    public function test_ambiguous_or_private_public_manifest_is_rejected(): void
    {
        [$private, $public] = $this->pair();
        foreach ([
            [['kid' => 'active', 'pem' => $public, 'retiredAt' => null], ['kid' => 'active', 'pem' => $public, 'retiredAt' => now()->timestamp]],
            [['kid' => 'active', 'pem' => $private, 'retiredAt' => null]],
            [['kid' => 'active', 'pem' => $public, 'retiredAt' => null], ['kid' => 'old', 'pem' => $public, 'retiredAt' => now()->timestamp + 60]],
        ] as $keys) {
            $this->ring('active', $private, $keys);
            try {
                app(ActorKeys::class)->publicKeys();
                $this->fail('Invalid key manifest was accepted.');
            } catch (HttpException $error) {
                $this->assertSame(503, $error->getStatusCode());
            }
        }
    }

    public function test_public_discovery_exposes_no_private_material_and_retains_configuration_gate(): void
    {
        [$private, $public] = $this->pair();
        $this->ring('active', $private, [['kid' => 'active', 'pem' => $public, 'retiredAt' => null]]);
        Route::middleware('web')->group(base_path('routes/web.php'));
        $response = $this->getJson('/.well-known/jwks.json')->assertOk()->assertHeader('Cache-Control');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $response->assertJsonPath('keys.0.kid', 'active')->assertJsonPath('keys.0.kty', 'RSA');
        $fields = array_keys($response->json('keys.0'));
        sort($fields);
        $this->assertSame(['alg', 'e', 'kid', 'kty', 'n', 'use'], $fields);
        $response->assertDontSee('PRIVATE KEY')->assertDontSee($private);
        config(['identity.enabled' => false]);
        $this->getJson('/.well-known/jwks.json')->assertNotFound();
    }

    public function test_signing_cannot_extend_the_five_minute_lifetime(): void
    {
        [$private, $public] = $this->pair();
        $this->ring('active', $private, [['kid' => 'active', 'pem' => $public, 'retiredAt' => null]]);
        $this->expectException(HttpException::class);
        app(ActorKeys::class)->sign([...$this->claims(), 'exp' => now()->timestamp + 301]);
    }
}
