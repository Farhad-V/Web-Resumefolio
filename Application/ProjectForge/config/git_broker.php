<?php

return [
    'enabled' => (bool) env('GIT_BROKER_ENABLED', false),
    'signing_key' => is_file(env('GIT_BROKER_SIGNING_KEY_FILE', '')) ? trim(file_get_contents(env('GIT_BROKER_SIGNING_KEY_FILE'))) : '',
];
