<?php

return [
    'global_bytes' => 3 * 1024 ** 3,
    'repository_bytes' => 512 * 1024 ** 2,
    'receive_slots' => 2,
    'service_secret' => is_file(env('GIT_LEDGER_SECRET_FILE', '')) ? trim(file_get_contents(env('GIT_LEDGER_SECRET_FILE'))) : '',
];
