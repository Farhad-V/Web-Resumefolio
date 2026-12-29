<?php

$read = static fn ($path) => is_string($path) && is_file($path) ? file_get_contents($path) : '';

return ['enabled' => (bool) env('IDENTITY_ENABLED', false),
    'local_loopback' => (bool) env('IDENTITY_LOCAL_LOOPBACK', false),
    'issuer' => env('IDENTITY_CORE_ISSUER', ''),
    'redirect' => env('IDENTITY_FORGE_REDIRECT', ''), 'client_id' => env('IDENTITY_CLIENT_ID', ''),
    'public_key' => $read(env('IDENTITY_PUBLIC_KEY_FILE')),
    'jwks_url' => env('IDENTITY_JWKS_URL', ''), 'allow_static_test_key' => false,
    'status_secret' => trim($read(env('IDENTITY_STATUS_SECRET_FILE')))];
