<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\TrashReclamation;
use App\Support\DomainUuid;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ReclaimPrivateTrash extends Command
{
    protected $signature = 'trash:reclaim {owner} {kind : application or draft} {resource?} {--environment=} {--database=} {--review=} {--limit=20} {--expected-version=} {--apply}';

    protected $description = 'List or preview expired private trash; apply one reviewed record only on guarded local/test Core targets';

    public function handle(TrashReclamation $trash): int
    {
        $connection = config('database.connections.mysql');
        $testing = app()->environment('testing');
        $database = $testing ? 'resumefolio_core_test' : 'resumefolio_core_dev';
        $username = $testing ? 'rf_core_test' : 'rf_core';
        if ((! $testing && ! app()->environment('local')) || config('database.default') !== 'mysql'
            || $this->option('environment') !== app()->environment() || $this->option('database') !== $database
            || ! empty($connection['url']) || ! empty($connection['unix_socket'])
            || ! empty($connection['read']) || ! empty($connection['write'])
            || $connection['host'] !== 'core-db' || (string) $connection['port'] !== '3306'
            || $connection['database'] !== $database || $connection['username'] !== $username
            || DB::selectOne('SELECT DATABASE() AS name')->name !== $database) {
            $this->error('Refusing an unrecognized reclamation target.');

            return self::FAILURE;
        }
        $kind = $this->argument('kind');
        $resource = $this->argument('resource');
        $review = $this->option('review');
        $version = $this->option('expected-version');
        $apply = (bool) $this->option('apply');
        $limit = $this->option('limit');
        if (! in_array($kind, ['application', 'draft'], true)
            || ! is_string($review) || preg_match('/\AGH-[1-9][0-9]*(?:-[A-Za-z0-9]{1,32})?\z/', $review) !== 1
            || ! is_string($limit) || preg_match('/\A[1-9][0-9]{0,2}\z/', $limit) !== 1 || (int) $limit > 100
            || ($apply && ($resource === null || ! is_string($version) || preg_match('/\A[1-9][0-9]{0,15}\z/', $version) !== 1 || (int) $version > 9007199254740991))
            || (! $apply && $version !== null)) {
            $this->error('Supply a review reference, a valid kind and limit; apply requires one resource and its preview version.');

            return self::FAILURE;
        }
        try {
            $owner = User::query()->findOrFail(DomainUuid::bytes($this->argument('owner')));
            if ($resource === null) {
                $this->line(json_encode(['kind' => $kind, 'candidates' => $trash->candidates($owner, $kind, (int) $limit)], JSON_THROW_ON_ERROR));

                return self::SUCCESS;
            }
            $result = $trash->inspect($owner, $kind, $resource, $apply, $version === null ? null : (int) $version, $review);
        } catch (HttpException|ModelNotFoundException) {
            $this->error('The requested owned resource is unavailable.');

            return self::FAILURE;
        }
        $this->line(json_encode($result, JSON_THROW_ON_ERROR));

        return ! $apply || $result['outcome'] === 'reclaimed' ? self::SUCCESS : self::FAILURE;
    }
}
