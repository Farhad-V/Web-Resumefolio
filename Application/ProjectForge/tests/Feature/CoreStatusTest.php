<?php

namespace Tests\Feature;

use App\Identity\CoreIdentity;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CoreStatusTest extends TestCase
{
    private function claims(): object
    {
        return (object) ['sub' => '11111111-1111-4111-8111-111111111111', 'generation' => 2, 'session' => str_repeat('b', 64)];
    }

    private function service(Client $http): CoreIdentity
    {
        config(['identity.issuer' => 'https://core.invalid', 'identity.redirect' => 'https://forge.invalid/identity/callback',
            'identity.client_id' => '11111111-1111-4111-8111-111111111138', 'identity.public_key' => 'not-used-by-status-parser',
            'identity.status_secret' => str_repeat('s', 64)]);

        return new class($http) extends CoreIdentity
        {
            public function __construct(private Client $http) {}

            public function client(): Client
            {
                return $this->http;
            }
        };
    }

    public function test_malformed_or_wrong_subject_status_never_becomes_positive_authority(): void
    {
        $subject = $this->claims()->sub;
        foreach ([
            ['userId' => $subject, 'active' => 'true', 'entitled' => true],
            ['userId' => '22222222-2222-4222-8222-222222222222', 'active' => true, 'entitled' => true],
            ['userId' => $subject, 'active' => true],
            ['userId' => $subject, 'active' => true, 'entitled' => true, 'extra' => 'unselected'],
            'not-json',
        ] as $body) {
            $handler = new MockHandler([new Response(200, ['Content-Type' => 'application/json'], is_array($body) ? json_encode($body, JSON_THROW_ON_ERROR) : $body)]);
            try {
                $this->service(new Client(['handler' => $handler]))->status($this->claims());
                $this->fail('Malformed authority must fail closed.');
            } catch (HttpException $e) {
                $this->assertSame(503, $e->getStatusCode());
            }
        }
    }

    public function test_status_is_current_and_service_credential_is_narrow(): void
    {
        $history = [];
        $subject = $this->claims()->sub;
        $mock = new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], json_encode(['entitled' => true, 'active' => true, 'userId' => $subject], JSON_THROW_ON_ERROR)),
            new Response(200, ['Content-Type' => 'application/json'], json_encode(['userId' => $subject, 'active' => true, 'entitled' => false], JSON_THROW_ON_ERROR)),
            new ConnectException('Synthetic outage', new Request('GET', 'https://core.invalid')),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $service = $this->service(new Client(['handler' => $stack]));
        $service->status($this->claims());
        foreach ([403, 503] as $expected) {
            try {
                $service->status($this->claims());
                $this->fail('An earlier positive status cannot bypass a current denial/outage.');
            } catch (HttpException $e) {
                $this->assertSame($expected, $e->getStatusCode());
            }
        }
        $this->assertCount(3, $history);
        $request = $history[0]['request'];
        $this->assertSame('Bearer '.str_repeat('s', 64), $request->getHeaderLine('Authorization'));
        $this->assertSame('/api/identity/status/'.$subject, $request->getUri()->getPath());
        parse_str($request->getUri()->getQuery(), $query);
        $this->assertSame(['generation' => '2', 'session' => str_repeat('b', 64)], $query);
    }
}
