<?php

namespace App\Console\Commands;

use App\Services\GitRecoveryInventory;
use App\Services\GitStorageLedger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class InspectGitReservations extends Command
{
    protected $signature = 'git:inspect-reservations {repository} {--environment=} {--database=} {--recovery}';

    protected $description = 'Read one repository ledger on an explicitly matching local/test Forge target; never apply cleanup';

    public function handle(GitStorageLedger $ledger, GitRecoveryInventory $recovery): int
    {
        $connection = config('database.connections.mysql');
        $testing = app()->environment('testing');
        $database = $testing ? 'projectforge_test' : 'projectforge_dev';
        $username = $testing ? 'rf_forge_test' : 'rf_forge';
        if ((! $testing && ! app()->environment('local')) || config('database.default') !== 'mysql'
            || $this->option('environment') !== app()->environment() || $this->option('database') !== $database
            || ! empty($connection['url']) || ! empty($connection['unix_socket'])
            || ! empty($connection['read']) || ! empty($connection['write'])
            || $connection['host'] !== 'forge-db' || (string) $connection['port'] !== '3306'
            || $connection['database'] !== $database || $connection['username'] !== $username
            || DB::selectOne('SELECT DATABASE() AS name')->name !== $database) {
            $this->error('Refusing an unrecognized Git inspection target.');

            return self::FAILURE;
        }
        $result = $this->option('recovery') ? $recovery->inspect($this->argument('repository')) : $ledger->inspectRepository($this->argument('repository'));
        $this->line(json_encode($result, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
