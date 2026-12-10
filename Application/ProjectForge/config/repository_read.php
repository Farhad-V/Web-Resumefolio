<?php

return [
    'enabled' => (bool) env('REPOSITORY_READ_ENABLED', false),
    'url' => env('REPOSITORY_READ_URL', ''),
    'ca_file' => env('REPOSITORY_READ_CA_FILE'),
];
