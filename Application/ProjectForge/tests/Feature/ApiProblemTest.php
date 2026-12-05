<?php

namespace Tests\Feature;

use App\Api\ApiProblem;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ApiProblemTest extends TestCase
{
    public function test_throttle_errors_keep_retry_guidance_without_private_headers_or_messages(): void
    {
        $response = ApiProblem::response(new HttpException(429, 'private-message', null, ['Retry-After' => '17', 'X-Private' => 'private-header']));
        $this->assertSame(429, $response->getStatusCode());
        $this->assertSame('17', $response->headers->get('Retry-After'));
        $this->assertFalse($response->headers->has('X-Private'));
        $this->assertSame('rate_limited', $response->getData(true)['error']['code']);
        $this->assertStringNotContainsString('private-', $response->getContent());
    }

    public function test_framework_input_and_method_failures_use_the_documented_codes(): void
    {
        foreach ([400 => 'invalid_json', 405 => 'method_not_allowed', 413 => 'payload_too_large', 415 => 'unsupported_media_type'] as $status => $code) {
            $response = ApiProblem::response(new HttpException($status));
            $this->assertSame($status, $response->getStatusCode());
            $this->assertSame($code, $response->getData(true)['error']['code']);
        }
    }
}
