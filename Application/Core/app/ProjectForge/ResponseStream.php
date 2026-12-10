<?php

namespace App\ProjectForge;

use GuzzleHttp\Psr7\StreamDecoratorTrait;
use Psr\Http\Message\StreamInterface;

class ResponseStream implements StreamInterface
{
    use StreamDecoratorTrait;

    public function write(string $string): int
    {
        if (strlen($string) > 8388608 - $this->stream->tell()) {
            throw new \RuntimeException('Forge response budget exceeded.');
        }

        return $this->stream->write($string);
    }
}
