<?php

$mode = $argv[1] ?? '';
$expected = [
    'core-db' => ['resumefolio_core', 'rf_core'],
];
$owner = $expected[getenv('DB_HOST')] ?? null;
$testing = $mode === 'test';
$suffix = $testing ? '_test' : '_dev';
$userSuffix = $testing ? '_test' : '';
if (! in_array($mode, ['dev', 'test'], true) || ! $owner
    || getenv('APP_ENV') !== ($testing ? 'testing' : 'local')
    || getenv('DB_CONNECTION') !== 'mysql' || getenv('DB_PORT') !== '3306'
    || getenv('DB_DATABASE') !== $owner[0].$suffix
    || getenv('DB_USERNAME') !== $owner[1].$userSuffix) {
    fwrite(STDERR, "Refusing an unexpected local migration target.\n");
    exit(1);
}
