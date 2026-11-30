<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\StorageReservations;
use App\Support\DomainUuid;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class ReconcileStorage extends Command
{
    protected $signature = 'storage:reconcile {owner} {reservation} {--environment=} {--database=} {--review=} {--expected-version=} {--apply}';

    protected $description = 'Preview one owned storage ticket; apply only against guarded local/test Core targets';

    public function handle(StorageReservations $reservations): int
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
            $this->error('Refusing an unrecognized reconciliation target.');

            return self::FAILURE;
        }
        $review = $this->option('review');
        $version = $this->option('expected-version');
        if (! is_string($review) || preg_match('/\A(?:I41-T03|GH-[1-9][0-9]*)(?:-[A-Za-z0-9]{1,32})?\z/', $review) !== 1
            || ($this->option('apply') && (! is_string($version) || preg_match('/\A[1-9][0-9]{0,15}\z/', $version) !== 1 || (int) $version > 9007199254740991))) {
            $this->error('Supply a review reference and, for apply, the preview version.');

            return self::FAILURE;
        }
        $owner = User::query()->findOrFail(DomainUuid::bytes($this->argument('owner')));
        $reservation = (string) Uuid::fromBytes(DomainUuid::bytes($this->argument('reservation')));
        // This is a trusted local operator, not an authenticated user session.
        // Record its review separately before permitting owner-scoped cleanup.
        if ($this->option('apply')) {
            DB::table('audit_events')->insert(['id' => Uuid::uuid7()->getBytes(), 'actor_id' => null,
                'resource_id' => $owner->id, 'event_type' => 'storage.operator_review', 'outcome' => 'pending',
                'metadata_json' => json_encode(['review' => $review, 'reservation_id' => $reservation], JSON_THROW_ON_ERROR),
                'occurred_at' => now()->format('Y-m-d H:i:s.u')]);
        }
        $result = $reservations->reconcile($owner, null, $reservation, $version === null ? null : (int) $version, (bool) $this->option('apply'), $review);
        $this->line(json_encode($result, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
