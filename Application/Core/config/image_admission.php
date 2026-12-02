<?php

return [
    // A configured CLI binary is required; PHP_BINARY can refer to an FPM executable.
    'php_binary' => env('IMAGE_PHP_BINARY', '/usr/local/bin/php'),
];
