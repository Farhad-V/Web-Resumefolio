<?php

return [
    // Selected T06 ceilings. Persisted policy may lower, never exceed these values.
    'global_bytes' => 5 * 1024 ** 3,
    'user_bytes' => 1024 ** 3,
    'file_bytes' => ['video' => 250 * 1024 ** 2, 'audio' => 50 * 1024 ** 2, 'pdf' => 15 * 1024 ** 2, 'image' => 10 * 1024 ** 2, 'text' => 2 * 1024 ** 2],
    'minimum_free_bytes' => 10 * 1024 ** 3,
    'minimum_free_percent' => 25,
];
