<?php

namespace App\Identity;

use Firebase\JWT\JWT;
use Throwable;

class ActorKeys
{
    private function require(bool $valid): void
    {
        abort_unless($valid, 503, 'Identity signing keys are unavailable.');
    }

    private function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public function publicKeys(): array
    {
        $kid = config('actor_keys.kid');
        $raw = config('actor_keys.public_manifest');
        $this->require(is_string($kid) && preg_match('/\A[A-Za-z0-9._-]{1,64}\z/', $kid) === 1
            && is_string($raw) && strlen($raw) <= 65536);
        try {
            $manifest = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            abort(503, 'Identity signing keys are unavailable.');
        }
        $this->require(is_array($manifest) && array_keys($manifest) === ['keys']
            && is_array($manifest['keys']) && array_is_list($manifest['keys'])
            && count($manifest['keys']) >= 1 && count($manifest['keys']) <= 8);
        $seen = [];
        $keys = [];
        $active = false;
        $now = now()->timestamp;
        foreach ($manifest['keys'] as $entry) {
            $this->require(is_array($entry) && count($entry) === 3
                && array_diff(array_keys($entry), ['kid', 'pem', 'retiredAt']) === []
                && is_string($entry['kid']) && preg_match('/\A[A-Za-z0-9._-]{1,64}\z/', $entry['kid']) === 1
                && ! isset($seen[$entry['kid']]) && is_string($entry['pem']) && strlen($entry['pem']) <= 16384);
            $seen[$entry['kid']] = true;
            $this->require(! str_contains($entry['pem'], 'PRIVATE KEY'));
            $public = @openssl_pkey_get_public($entry['pem']);
            $details = $public === false ? false : openssl_pkey_get_details($public);
            $this->require(is_array($details) && $details['type'] === OPENSSL_KEYTYPE_RSA
                && $details['bits'] >= 2048 && $details['bits'] <= 4096
                && isset($details['rsa']['n'], $details['rsa']['e']));
            if ($entry['kid'] === $kid) {
                $this->require($entry['retiredAt'] === null);
                $active = true;
            } else {
                $this->require(is_int($entry['retiredAt']) && $entry['retiredAt'] >= 0 && $entry['retiredAt'] <= $now);
                if ($now >= $entry['retiredAt'] + 300) {
                    continue;
                }
            }
            $key = ['kty' => 'RSA', 'use' => 'sig', 'alg' => 'RS256', 'kid' => $entry['kid'],
                'n' => $this->encode($details['rsa']['n']), 'e' => $this->encode($details['rsa']['e'])];
            if ($entry['retiredAt'] !== null) {
                $key['rf_retired_at'] = $entry['retiredAt'];
            }
            $keys[] = $key;
        }
        $this->require($active);

        return ['keys' => $keys];
    }

    public function sign(array $claims): string
    {
        $now = now()->timestamp;
        $this->require(isset($claims['iat'], $claims['nbf'], $claims['exp'])
            && is_int($claims['iat']) && is_int($claims['nbf']) && is_int($claims['exp'])
            && $claims['iat'] <= $now && $claims['nbf'] <= $now && $claims['nbf'] >= $claims['iat']
            && $claims['exp'] > $now && $claims['exp'] - $claims['iat'] <= 300);
        $keys = $this->publicKeys()['keys'];
        $kid = config('actor_keys.kid');
        $public = null;
        foreach ($keys as $key) {
            if ($key['kid'] === $kid) {
                $public = $key;
            }
        }
        $private = config('actor_keys.private_key');
        $this->require(is_string($private) && strlen($private) <= 16384);
        $handle = @openssl_pkey_get_private($private);
        $details = $handle === false ? false : openssl_pkey_get_details($handle);
        $this->require(is_array($details) && $details['type'] === OPENSSL_KEYTYPE_RSA && is_array($public)
            && hash_equals($public['n'], $this->encode($details['rsa']['n']))
            && hash_equals($public['e'], $this->encode($details['rsa']['e'])));

        try {
            return JWT::encode($claims, $private, 'RS256', $kid);
        } catch (Throwable) {
            abort(503, 'Identity signing keys are unavailable.');
        }
    }
}
