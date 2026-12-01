<?php

namespace App\Identity;

use GuzzleHttp\Psr7\StreamDecoratorTrait;
use Psr\Http\Message\StreamInterface;

class BoundedResponseStream implements StreamInterface
{
    use StreamDecoratorTrait;

    public function write(string $string): int
    {
        if (strlen($string) > 65536 - $this->stream->tell()) {
            throw new \RuntimeException('Identity response exceeds its budget.');
        }

        return $this->stream->write($string);
    }
}
