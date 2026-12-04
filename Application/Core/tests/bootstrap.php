<?php

require_once __DIR__.'/../vendor/autoload.php';

// Register before PHPUnit's shutdown handler, which otherwise hides the fatal cause.
// Keep enough space to emit a bounded, credential-free diagnostic after exhaustion.
$testEmergencyMemory = str_repeat(' ', 65536);
register_shutdown_function(static function () use (&$testEmergencyMemory): void {
    $error = error_get_last();
    if ($error === null || ! in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
        return;
    }
    $testEmergencyMemory = null;
    fwrite(STDERR, 'Core test fatal: type='.$error['type'].'; peak_bytes='.memory_get_peak_usage(true).'; memory_limit='.ini_get('memory_limit').PHP_EOL);
    if (str_starts_with($error['message'], 'Allowed memory size of ')) {
        fwrite(STDERR, $error['message'].PHP_EOL);
    }
});
