<?php

namespace Tests\Feature;

use App\Identity\BoundedResponseStream;
use GuzzleHttp\Psr7\Utils;
use Tests\TestCase;

class IdentityResponseBudgetTest extends TestCase
{
    public function test_response_bytes_are_bounded_before_buffering(): void
    {
        $stream = new BoundedResponseStream(Utils::streamFor(''));
        $this->assertSame(65536, $stream->write(str_repeat('x', 65536)));
        try {
            $stream->write('x');
            $this->fail('Overflow must not enter the response buffer.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Identity response exceeds its budget.', $e->getMessage());
        }
        $this->assertSame(65536, $stream->getSize());
    }
}
