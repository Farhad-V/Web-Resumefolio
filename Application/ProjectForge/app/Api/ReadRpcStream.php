<?php

namespace App\Api;

use GuzzleHttp\Psr7\StreamDecoratorTrait;
use Psr\Http\Message\StreamInterface;

class ReadRpcStream implements StreamInterface
{
    use StreamDecoratorTrait;

    public function write(string $string): int
    {
        if (strlen($string) > 16777216 - $this->stream->tell()) {
            throw new \RuntimeException('Native read response budget exceeded.');
        }

        return $this->stream->write($string);
    }
}
