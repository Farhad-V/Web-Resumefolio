<?php

namespace Tests\Feature;

use App\Models\User;
use DateTimeImmutable;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Bridge\User as OAuthUser;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Laravel\Passport\PassportServiceProvider;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Exception\OAuthServerException;
use Tests\TestCase;

/** Compatibility probes of STOCK defaults, not acceptance of our SSO contract. */
class PassportCompatibilitySpikeTest extends TestCase
{
    use DatabaseTransactions;

    private const REDIRECT = 'https://forge.invalid/identity/callback';

    private const VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';

    private const CHALLENGE = 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM';

    private Client $client;

    private string $publicKey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('resumefolio_core_test', DB::selectOne('SELECT DATABASE() AS name')->name);
        Passport::ignoreRoutes();
        $this->app->register(PassportServiceProvider::class);
        Passport::tokensCan(['forge:identity' => 'Synthetic identity compatibility probe']);
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $private);
        $this->publicKey = openssl_pkey_get_details($key)['key'];
        config(['passport.private_key' => $private, 'passport.public_key' => $this->publicKey]);
        $this->client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('I38-T01a synthetic public client', [self::REDIRECT], false);
    }

    private function authorize(string $subject = '7', array $overrides = []): string
    {
        $request = (new ServerRequest('GET', 'https://core.invalid/oauth/authorize'))->withQueryParams([
            'response_type' => 'code', 'client_id' => $this->client->id, 'redirect_uri' => self::REDIRECT,
            'scope' => 'forge:identity', 'state' => bin2hex(random_bytes(32)),
            'code_challenge' => self::CHALLENGE, 'code_challenge_method' => 'S256', ...$overrides,
        ]);
        $server = app(AuthorizationServer::class);
        $authorization = $server->validateAuthorizationRequest($request);
        // Numeric 7 is deliberately NOT a Core account. It isolates the package
        // schema/defaults after the real UUID compatibility test below fails.
        $authorization->setUser(new OAuthUser($subject));
        $authorization->setAuthorizationApproved(true);
        $response = $server->completeAuthorizationRequest($authorization, new Response);
        parse_str(parse_url($response->getHeaderLine('Location'), PHP_URL_QUERY), $query);

        return $query['code'];
    }

    private function exchange(string $code, string $verifier = self::VERIFIER, string $redirect = self::REDIRECT): array
    {
        $request = (new ServerRequest('POST', 'https://core.invalid/oauth/token'))->withParsedBody([
            'grant_type' => 'authorization_code', 'client_id' => $this->client->id,
            'redirect_uri' => $redirect, 'code' => $code, 'code_verifier' => $verifier,
        ]);
        $response = app(AuthorizationServer::class)->respondToAccessTokenRequest($request, new Response);

        return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_stock_auth_code_schema_cannot_store_the_real_canonical_core_subject(): void
    {
        $user = User::factory()->create(['projectforge_entitlement' => true]);
        try {
            $this->authorize($user->getAuthIdentifier());
            $this->fail('Stock package BIGINT must not be mistaken for UUID compatibility.');
        } catch (QueryException $exception) {
            $this->assertSame('01000', $exception->errorInfo[0]);
            $this->assertSame(1265, $exception->errorInfo[1]);
        }
        $this->assertDatabaseCount('oauth_auth_codes', 0);
        $this->assertDatabaseCount('oauth_access_tokens', 0);
    }

    public function test_stock_oauth_token_is_not_the_actor_jwt_and_defaults_need_explicit_mvp_policy(): void
    {
        $code = $this->authorize();
        $expiry = new DateTimeImmutable(DB::table('oauth_auth_codes')->sole()->expires_at);
        $remaining = $expiry->getTimestamp() - time();
        $this->assertGreaterThan(580, $remaining);
        $this->assertLessThanOrEqual(600, $remaining);
        $result = $this->exchange($code);
        // Cryptographic verification uses an independent library and an
        // ephemeral public key, not an unverified JWT payload decode.
        $claims = JWT::decode($result['access_token'], new Key($this->publicKey, 'RS256'));
        $this->assertFalse(property_exists($claims, 'iss'));
        $this->assertSame($this->client->id, $claims->aud);
        $this->assertNotSame('projectforge-api', $claims->aud);
        $this->assertSame('7', $claims->sub);
        $this->assertGreaterThan(300, $claims->exp - $claims->iat);
        $this->assertSame(['forge:identity'], $claims->scopes);
        $this->assertNotEmpty($result['refresh_token']);
        $this->assertDatabaseCount('oauth_access_tokens', 1);
        $this->assertDatabaseCount('oauth_refresh_tokens', 1);
    }

    public function test_stock_pkce_verifier_redirect_code_replay_and_unknown_scope_are_denied(): void
    {
        foreach (['verifier', 'redirect', 'replay', 'scope'] as $case) {
            $expectedTokens = DB::table('oauth_access_tokens')->count();
            try {
                if ($case === 'scope') {
                    $this->authorize(overrides: ['scope' => 'forged:scope']);
                } else {
                    $code = $this->authorize();
                    if ($case === 'replay') {
                        $this->exchange($code);
                        $expectedTokens++;
                    }
                    $this->exchange($code, $case === 'verifier' ? str_repeat('z', 43) : self::VERIFIER,
                        $case === 'redirect' ? 'https://attacker.invalid/callback' : self::REDIRECT);
                }
                $this->fail('Package must deny '.$case.'.');
            } catch (OAuthServerException $exception) {
                $this->assertContains($exception->getHttpStatusCode(), [400, 401]);
                $this->assertSame($expectedTokens, DB::table('oauth_access_tokens')->count());
            }
        }
    }
}
