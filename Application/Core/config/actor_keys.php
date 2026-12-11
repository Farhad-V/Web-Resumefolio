<?php

$read = static fn ($path) => is_string($path) && is_file($path) ? file_get_contents($path) : '';

return [
    'kid' => env('IDENTITY_ACTOR_KEY_ID', ''),
    'private_key' => $read(env('IDENTITY_ACTOR_PRIVATE_KEY_FILE')),
    'public_manifest' => $read(env('IDENTITY_ACTOR_PUBLIC_MANIFEST_FILE')),
];
