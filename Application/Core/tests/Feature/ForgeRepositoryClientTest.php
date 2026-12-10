<?php

namespace Tests\Feature;

use App\Auth\SessionAuthentication;
use App\Models\User;
use App\ProjectForge\RepositoryClient;
use App\ProjectForge\ResponseStream;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ForgeRepositoryClientTest extends TestCase
{
    use DatabaseTransactions;

    private string $publicKey;

    protected function setUp(): void
    {
        parent::setUp();
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $private);
        $this->publicKey = openssl_pkey_get_details($key)['key'];
        config([
            'identity.enabled' => true, 'identity.issuer' => 'https://core.example.test/',
            'identity.private_key' => $private,
            'forge_api.enabled' => true, 'forge_api.origin' => 'https://forge.example.test',
            'forge_api.ca_file' => null,
        ]);
        Http::preventStrayRequests();
    }

    private function request(User $user): Request
    {
        $request = Request::create('/workspace/projectforge');
        $session = new Store('consumer-test', new ArraySessionHandler(120));
        $session->start();
        $request->setLaravelSession($session);
        $request->setUserResolver(fn () => $user);
        SessionAuthentication::begin($request, $user);

        return $request;
    }

    public function test_current_user_scoped_token_and_cursor_are_sent_only_to_forge(): void
    {
        $user = User::factory()->create(['projectforge_entitlement' => true]);
        $request = $this->request($user);
        $expected = ['data' => [
            ['id' => '11111111-1111-4111-8111-111111111138', 'displayName' => 'Synthetic repository'],
        ], 'nextCursor' => null];
        Http::fake(['forge.example.test/*' => Http::response($expected)]);
        $result = app(RepositoryClient::class)->repositories($request, 1, 'opaque-cursor');
        $this->assertSame($expected, $result);
        Http::assertSent(function ($outgoing) use ($user, $request) {
            $jwt = substr($outgoing->header('Authorization')[0], 7);
            $claims = JWT::decode($jwt, new Key($this->publicKey, 'RS256'));
            $this->assertSame($user->getAuthIdentifier(), $claims->sub);
            $this->assertSame('https://core.example.test/', $claims->iss);
            $this->assertSame('projectforge-api', $claims->aud);
            $this->assertSame(['repository:read'], $claims->scope);
            $this->assertSame(hash('sha256', $request->session()->getId()), $claims->session);
            $this->assertLessThanOrEqual(300, $claims->exp - $claims->iat);
            $this->assertSame(1, $outgoing['limit']);
            $this->assertSame('opaque-cursor', $outgoing['cursor']);

            return str_starts_with($outgoing->url(), 'https://forge.example.test/api/v1/repositories?');
        });
        Http::assertSentCount(1);
    }

    public function test_changed_entitlement_and_session_are_rechecked_before_network_access(): void
    {
        Http::fake();
        $client = app(RepositoryClient::class);
        $user = User::factory()->create(['projectforge_entitlement' => true]);
        $request = $this->request($user);
        foreach ([
            ['projectforge_entitlement' => false],
            ['projectforge_entitlement' => true, 'session_generation' => 2],
        ] as $changes) {
            DB::table('users')->where('id', $user->id)->update($changes);
            try {
                $client->repositories($request);
                $this->fail('Stale authority was accepted.');
            } catch (HttpException $error) {
                $this->assertContains($error->getStatusCode(), [401, 403]);
            }
        }
        Http::assertNothingSent();
    }

    public function test_remote_denials_and_malformed_results_do_not_become_empty_success(): void
    {
        $request = $this->request(User::factory()->create(['projectforge_entitlement' => true]));
        foreach ([
            [403, ['private' => 'must not escape']],
            [200, ['data' => [], 'nextCursor' => null, 'unexpected' => 'private']],
            [200, ['data' => [], 'nextCursor' => 'nonempty']],
            [200, ['data' => [['id' => 'invalid', 'displayName' => 'bad']], 'nextCursor' => null]],
        ] as [$status, $payload]) {
            Http::swap(new Factory);
            Http::preventStrayRequests();
            Http::fake(['forge.example.test/*' => Http::response($payload, $status)]);
            try {
                app(RepositoryClient::class)->repositories($request);
                $this->fail('Invalid result was accepted.');
            } catch (HttpException $error) {
                $this->assertSame($status === 403 ? 403 : 503, $error->getStatusCode());
                $this->assertStringNotContainsString('must not escape', $error->getMessage());
            }
        }
    }

    public function test_transport_failure_has_no_automatic_retry(): void
    {
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;
            throw new ConnectionException('synthetic private transport detail');
        });
        $request = $this->request(User::factory()->create(['projectforge_entitlement' => true]));
        try {
            app(RepositoryClient::class)->repositories($request);
            $this->fail('Transport failure was accepted.');
        } catch (HttpException $error) {
            $this->assertSame(503, $error->getStatusCode());
            $this->assertSame('ProjectForge is unavailable.', $error->getMessage());
        }
        $this->assertSame(1, $calls);
    }

    public function test_response_sink_rejects_bytes_above_the_budget(): void
    {
        $stream = new ResponseStream(Utils::streamFor(fopen('php://temp/maxmemory:1048576', 'w+')));
        $stream->write(str_repeat('x', 8388608));
        $this->expectException(\RuntimeException::class);
        $stream->write('x');
    }
}
