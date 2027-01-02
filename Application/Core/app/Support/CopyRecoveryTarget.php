<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class CopyRecoveryTarget
{
    public static function recognized(mixed $environment, mixed $database): bool
    {
        $testing = app()->environment('testing');
        $name = $testing ? 'resumefolio_core_test' : 'resumefolio_core_dev';
        $connection = config('database.connections.mysql');

        return PHP_SAPI === 'cli' && PHP_OS_FAMILY === 'Linux' && ($testing || app()->environment('local')) && config('database.default') === 'mysql'
            && $environment === app()->environment() && $database === $name
            && empty($connection['url']) && empty($connection['unix_socket']) && empty($connection['read']) && empty($connection['write'])
            && $connection['host'] === 'core-db' && (string) $connection['port'] === '3306' && $connection['database'] === $name
            && $connection['username'] === ($testing ? 'rf_core_test' : 'rf_core') && DB::selectOne('SELECT DATABASE() AS name')->name === $name;
    }

    public static function maintenance(string $target): void
    {
        abort_unless(self::recognized(app()->environment(), config('database.connections.mysql.database'))
            && config('storage_admission.copy_recovery_enabled') === true
            && preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/', $target) === 1
            && hash_equals((string) config('storage_admission.copy_recovery_target'), $target)
            && config('app.maintenance.driver') === 'file' && app()->isDownForMaintenance(), 403, 'An explicit offline recovery target is required.');
    }
}
