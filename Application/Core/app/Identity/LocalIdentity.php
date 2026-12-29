<?php

namespace App\Identity;

/** Explicit loopback-only browser identity for the local Compose stack. */
final class LocalIdentity
{
    public const CORE = 'http://127.0.0.1:8180';

    public const FORGE = 'http://127.0.0.1:8181';

    public static function enabled(): bool
    {
        return app()->environment('local') && config('identity.enabled') === true
            && config('identity.local_loopback') === true
            && config('identity.issuer') === self::CORE
            && config('identity.redirect') === self::FORGE.'/identity/callback'
            && config('app.url') === 'http://127.0.0.1:8180'
            && config('database.default') === 'mysql'
            && config('database.connections.mysql.host') === 'core-db'
            && config('database.connections.mysql.database') === 'resumefolio_core_dev'
            && config('database.connections.mysql.username') === 'rf_core'
            && (int) config('database.connections.mysql.port') === 3306;
    }
}
