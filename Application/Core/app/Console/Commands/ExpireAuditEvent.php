<?php

namespace App\Console\Commands;

use App\Support\DomainUuid;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ExpireAuditEvent extends Command
{
    private const TERMINAL_ACCOUNT_EVENTS = [
        'account.state_changed', 'account.administrator_changed', 'account.revoke_sessions_changed',
        'account.session_ended', 'account.sessions_revoked', 'account.session_revoked',
        'account.password_reset', 'account.factor_enabled', 'account.factor_disabled',
        'audit.event_expired',
    ];

    protected $signature = 'audit:expire {event?} {--environment=} {--database=} {--review=} {--limit=20} {--expected-occurred-at=} {--apply}';

    protected $description = 'List or preview terminal audit records past 180 days; apply one reviewed record only on guarded Core local/test targets';

    public function handle(): int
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
            $this->error('Refusing an unrecognized audit expiry target.');

            return self::FAILURE;
        }
        $event = $this->argument('event');
        $review = $this->option('review');
        $limit = $this->option('limit');
        $expected = $this->option('expected-occurred-at');
        $apply = (bool) $this->option('apply');
        if (! is_string($review) || preg_match('/\AGH-[1-9][0-9]*(?:-[A-Za-z0-9]{1,32})?\z/', $review) !== 1
            || ! is_string($limit) || preg_match('/\A[1-9][0-9]{0,2}\z/', $limit) !== 1 || (int) $limit > 100
            || ($apply && ($event === null || ! is_string($expected) || preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\.[0-9]{6}\z/', $expected) !== 1))
            || (! $apply && $expected !== null)) {
            $this->error('Supply a review reference and bounded limit; apply requires one event and its exact preview timestamp.');

            return self::FAILURE;
        }
        $cutoff = now('UTC')->subDays(180)->format('Y-m-d H:i:s.u');
        if ($event === null) {
            $rows = DB::table('audit_events')->whereNull('operation_id')
                ->whereIn('event_type', self::TERMINAL_ACCOUNT_EVENTS)
                ->whereIn('outcome', ['accepted', 'denied', 'failed'])->where('occurred_at', '<=', $cutoff)
                ->orderBy('occurred_at')->orderBy('id')->limit((int) $limit)->get(['id', 'occurred_at']);
            $this->line(json_encode(['candidates' => $rows->map(fn ($row) => [
                'id' => (string) Uuid::fromBytes($row->id), 'occurredAt' => $row->occurred_at,
            ])->all()], JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }
        try {
            $id = DomainUuid::bytes($event);
        } catch (HttpException) {
            $this->error('The requested audit event is unavailable.');

            return self::FAILURE;
        }
        $result = DB::transaction(function () use ($id, $event, $expected, $review, $apply, $cutoff) {
            $query = DB::table('audit_events')->where('id', $id);
            $row = $query->lockForUpdate()->first(['id', 'operation_id', 'event_type', 'outcome', 'occurred_at']);
            if ($row === null) {
                // A receipt is distinct from the original and is written only on successful expiry.
                $receipt = DB::table('audit_events')->where('event_type', 'audit.event_expired')->where('resource_id', $id)
                    ->where('outcome', 'accepted')->first(['metadata_json']);
                $metadata = $receipt ? json_decode($receipt->metadata_json, true, flags: JSON_THROW_ON_ERROR) : [];

                return ['id' => $event, 'outcome' => $apply && ($metadata['review'] ?? null) === $review && ($metadata['occurredAt'] ?? null) === $expected ? 'expired' : 'unavailable'];
            }
            $result = ['id' => $event, 'occurredAt' => $row->occurred_at];
            if ($row->occurred_at > $cutoff) {
                return [...$result, 'outcome' => 'held_not_due'];
            }
            // Accepted can mean a request was started, not completed. Preserve
            // unclassified, operation-linked and nonterminal events even past the boundary.
            if ($row->operation_id !== null || ! in_array($row->event_type, self::TERMINAL_ACCOUNT_EVENTS, true)
                || ! in_array($row->outcome, ['accepted', 'denied', 'failed'], true)) {
                return [...$result, 'outcome' => 'held_reference'];
            }
            if (! $apply) {
                return [...$result, 'outcome' => 'eligible'];
            }
            if ($expected !== $row->occurred_at) {
                return [...$result, 'outcome' => 'stale'];
            }
            $query->delete();
            DB::table('audit_events')->insert([
                'id' => Uuid::uuid7()->getBytes(), 'actor_id' => null, 'resource_id' => $id,
                'event_type' => 'audit.event_expired', 'outcome' => 'accepted',
                'metadata_json' => json_encode(['review' => $review, 'occurredAt' => $row->occurred_at], JSON_THROW_ON_ERROR),
                'occurred_at' => now('UTC')->format('Y-m-d H:i:s.u'),
            ]);

            return [...$result, 'outcome' => 'expired'];
        });
        $this->line(json_encode($result, JSON_THROW_ON_ERROR));

        return $apply ? ($result['outcome'] === 'expired' ? self::SUCCESS : self::FAILURE) : ($result['outcome'] === 'unavailable' ? self::FAILURE : self::SUCCESS);
    }
}
