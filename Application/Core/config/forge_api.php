<?php

return [
    'enabled' => (bool) env('FORGE_API_ENABLED', false),
    'origin' => env('FORGE_API_ORIGIN', ''),
    'ca_file' => env('FORGE_API_CA_FILE'),
];
