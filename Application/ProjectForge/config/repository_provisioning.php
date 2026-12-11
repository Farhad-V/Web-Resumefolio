<?php

return [
    'enabled' => (bool) env('REPOSITORY_PROVISIONING_ENABLED', false),
    'signing_key' => is_file(env('REPOSITORY_PROVISIONING_KEY_FILE', '')) ? trim(file_get_contents(env('REPOSITORY_PROVISIONING_KEY_FILE'))) : '',
];
