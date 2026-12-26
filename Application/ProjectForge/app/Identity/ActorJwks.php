<?php

namespace App\Identity;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use GuzzleHttp\Client;
use Throwable;

class ActorJwks
{
    public function client(): Client
    {
        return (new CoreIdentity)->client();
    }

    private function bytes(string $value): string
    {
        if (! preg_match('/\A[A-Za-z0-9_-]+\z/', $value)) {
            throw new \RuntimeException;
        }
        $raw = base64_decode(strtr($value, '-_', '+/'), true);
        if ($raw === false || rtrim(strtr(base64_encode($raw), '+/', '-_'), '=') !== $value) {
            throw new \RuntimeException;
        }

        return $raw;
    }

    private function object(string $raw): array
    {
        if (! json_decode($raw, false, 32, JSON_THROW_ON_ERROR) instanceof \stdClass) {
            throw new \RuntimeException;
        }
        $stack = [];
        for ($i = 0, $length = strlen($raw); $i < $length; $i++) {
            if ($raw[$i] === '"') {
                $start = $i;
                for ($i++; $i < $length; $i++) {
                    if ($raw[$i] === '\\') {
                        $i++;
                    } elseif ($raw[$i] === '"') {
                        break;
                    }
                }
                $next = $i + 1;
                while ($next < $length && str_contains(" \t\r\n", $raw[$next])) {
                    $next++;
                }
                if (($raw[$next] ?? '') === ':') {
                    $key = json_decode(substr($raw, $start, $i - $start + 1), true, flags: JSON_THROW_ON_ERROR);
                    $index = count($stack) - 1;
                    if ($index < 0 || ! is_array($stack[$index]) || isset($stack[$index][$key])) {
                        throw new \RuntimeException;
                    }
                    $stack[$index][$key] = true;
                }
            } elseif ($raw[$i] === '{') {
                $stack[] = [];
            } elseif ($raw[$i] === '[') {
                $stack[] = null;
            } elseif ($raw[$i] === '}' || $raw[$i] === ']') {
                array_pop($stack);
            }
        }

        return json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    }

    public function decode(string $token): object
    {
        abort_unless(strlen($token) <= 8192, 401);
        try {
            $parts = explode('.', $token);
            if (count($parts) !== 3 || strlen($parts[0]) > 1024) {
                throw new \RuntimeException;
            }
            $header = $this->object($this->bytes($parts[0]));
            $this->object($this->bytes($parts[1]));
            if (count($header) !== 3 || array_diff(array_keys($header), ['typ', 'alg', 'kid']) !== []
                || ($header['typ'] ?? null) !== 'JWT' || ($header['alg'] ?? null) !== 'RS256'
                || ! is_string($header['kid'] ?? null) || ! preg_match('/\A[A-Za-z0-9._-]{1,64}\z/', $header['kid'])) {
                throw new \RuntimeException;
            }
        } catch (Throwable) {
            abort(401, 'Invalid actor identity.');
        }
        $issuer = config('identity.issuer');
        $url = config('identity.jwks_url');
        $fixture = app()->environment('testing') && $issuer === 'http://identity-core:8000';
        abort_unless(is_string($issuer) && filter_var($issuer, FILTER_VALIDATE_URL)
            && parse_url($issuer, PHP_URL_USER) === null && parse_url($issuer, PHP_URL_PASS) === null
            && parse_url($issuer, PHP_URL_QUERY) === null && parse_url($issuer, PHP_URL_FRAGMENT) === null
            && (parse_url($issuer, PHP_URL_SCHEME) === 'https' || $fixture || LocalIdentity::enabled())
            && is_string($url) && $url === rtrim($issuer, '/').'/.well-known/jwks.json', 503);
        try {
            $response = $this->client()->get($url, ['headers' => ['Accept' => 'application/json']]);
            $raw = (string) $response->getBody();
            if ($response->getStatusCode() !== 200 || strlen($raw) > 65536
                || strtolower(trim(explode(';', $response->getHeaderLine('Content-Type'))[0])) !== 'application/json') {
                throw new \RuntimeException;
            }
            $set = $this->object($raw);
            if (array_keys($set) !== ['keys'] || ! is_array($set['keys']) || ! array_is_list($set['keys'])
                || count($set['keys']) < 1 || count($set['keys']) > 8) {
                throw new \RuntimeException;
            }
            $seen = [];
            $published = [];
            $keys = [];
            foreach ($set['keys'] as $entry) {
                if (! is_array($entry) || count($entry) < 6 || count($entry) > 7
                    || array_diff(array_keys($entry), ['kty', 'use', 'alg', 'kid', 'n', 'e', 'rf_retired_at']) !== []
                    || ($entry['kty'] ?? null) !== 'RSA' || ($entry['use'] ?? null) !== 'sig' || ($entry['alg'] ?? null) !== 'RS256'
                    || ! is_string($entry['kid'] ?? null) || ! preg_match('/\A[A-Za-z0-9._-]{1,64}\z/', $entry['kid'])
                    || isset($seen[$entry['kid']]) || ! is_string($entry['n'] ?? null) || ! is_string($entry['e'] ?? null)) {
                    throw new \RuntimeException;
                }
                $seen[$entry['kid']] = true;
                $modulus = $this->bytes($entry['n']);
                $exponent = $this->bytes($entry['e']);
                if (strlen($modulus) < 256 || strlen($modulus) > 512 || strlen($exponent) > 8) {
                    throw new \RuntimeException;
                }
                if (array_key_exists('rf_retired_at', $entry)) {
                    if (! is_int($entry['rf_retired_at']) || $entry['rf_retired_at'] < 0 || $entry['rf_retired_at'] > time()) {
                        throw new \RuntimeException;
                    }
                    if (time() >= $entry['rf_retired_at'] + 300) {
                        continue;
                    }
                }
                $published[] = $entry;
                $keys[$entry['kid']] = $entry;
            }
            $parsed = $published === [] ? [] : JWK::parseKeySet(['keys' => $published]);
        } catch (Throwable) {
            abort(503, 'Identity verification keys are unavailable.');
        }
        abort_unless(isset($parsed[$header['kid']]), 401, 'Invalid actor identity.');
        try {
            $claims = JWT::decode($token, $parsed);
        } catch (Throwable) {
            abort(401, 'Invalid actor identity.');
        }
        $retired = $keys[$header['kid']]['rf_retired_at'] ?? null;
        abort_unless($retired === null || (is_int($claims->iat ?? null) && is_int($claims->exp ?? null)
            && $claims->iat <= $retired && $claims->exp <= $retired + 300), 401, 'Invalid actor identity.');

        return $claims;
    }
}
