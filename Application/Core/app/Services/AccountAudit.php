<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Ramsey\Uuid\Uuid;

class AccountAudit
{
    private const EVENTS = [
        'account.invited', 'account.administrator_bootstrapped',
        'account.state_changed', 'account.administrator_changed',
        'account.revoke_sessions_changed', 'account.administration_rejected',
    ];

    private const OPERATIONS = ['state', 'administrator', 'revoke_sessions'];

    private const DENIED = [403, 404, 409, 422];

    // The request reached the authenticated administration controller. Record
    // an unsuccessful attempt only if the actor still has current authority.
    // No request payload, exception text, email or credentials enter this event.
    public function rejected(User $actor, SessionContext $context, string $target, string $operation, int $status): void
    {
        if (! in_array($operation, self::OPERATIONS, true) || ! in_array($status, self::DENIED, true)) {
            return;
        }

        DB::transaction(function () use ($actor, $context, $target, $operation, $status) {
            $current = User::query()->whereKey($actor->id)->lockForUpdate()->first();
            if (! $current || ! $context->administrator($current)) {
                return;
            }

            $targetId = null;
            if (Uuid::isValid($target) && (string) Uuid::fromString($target) === $target) {
                $bytes = Uuid::fromString($target)->getBytes();
                if (User::query()->whereKey($bytes)->exists()) {
                    $targetId = $bytes;
                }
            }

            DB::table('audit_events')->insert([
                'id' => Uuid::uuid7()->getBytes(), 'actor_id' => $current->getKey(), 'resource_id' => $targetId,
                'event_type' => 'account.administration_rejected', 'outcome' => 'denied',
                'metadata_json' => json_encode(['operation' => $operation, 'status' => $status], JSON_THROW_ON_ERROR),
                'occurred_at' => now('UTC')->format('Y-m-d H:i:s.u'),
            ]);
        });
    }

    public function history(User $actor, SessionContext $context, int $page): array
    {
        abort_unless($page >= 1 && $page <= 10000, 422);

        return DB::transaction(function () use ($actor, $context, $page) {
            $current = User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($current)->authorize('viewAccountAudit', User::class);
            abort_unless($context->administrator($current), 403);

            // Visibility is restricted to the selected administrative events
            // and the 180-day policy window. This query does not expire rows.
            $now = CarbonImmutable::now('UTC');
            $rows = DB::table('audit_events')->whereIn('event_type', self::EVENTS)
                ->where('occurred_at', '>=', $now->subDays(180)->format('Y-m-d H:i:s.u'))
                ->where('occurred_at', '<=', $now->format('Y-m-d H:i:s.u'))
                ->orderByDesc('occurred_at')->orderByDesc('id')
                ->simplePaginate(25, ['id', 'actor_id', 'resource_id', 'event_type', 'outcome', 'metadata_json', 'occurred_at'], 'page', $page);

            return [
                'events' => collect($rows->items())->map(fn ($row) => [
                    'id' => (string) Uuid::fromBytes($row->id),
                    'actorId' => $row->actor_id === null ? null : (string) Uuid::fromBytes($row->actor_id),
                    'targetId' => $row->resource_id === null ? null : (string) Uuid::fromBytes($row->resource_id),
                    'event' => $row->event_type,
                    'outcome' => $row->outcome,
                    'occurredAt' => CarbonImmutable::parse($row->occurred_at, 'UTC')->format('Y-m-d\TH:i:s\Z'),
                    'details' => $this->details($row->event_type, $row->metadata_json),
                ])->values()->all(),
                'page' => $page, 'hasMore' => $page < 10000 && $rows->hasMorePages(),
            ];
        });
    }

    private function details(string $event, string $json): array
    {
        $data = json_decode($json, true);
        if (! is_array($data)) {
            return [];
        }

        // Reconstruct a closed, typed projection; never return stored JSON.
        $safe = [];
        if ($event === 'account.administration_rejected') {
            if (in_array($data['operation'] ?? null, self::OPERATIONS, true)) {
                $safe['operation'] = $data['operation'];
            }
            if (in_array($data['status'] ?? null, self::DENIED, true)) {
                $safe['status'] = $data['status'];
            }

            return $safe;
        }
        if (! in_array($event, ['account.state_changed', 'account.administrator_changed', 'account.revoke_sessions_changed'], true)) {
            return $safe;
        }

        foreach (['old_state', 'new_state'] as $field) {
            if (in_array($data[$field] ?? null, ['invited', 'active', 'suspended', 'disabled'], true)) {
                $safe[$field] = $data[$field];
            }
        }
        foreach (['old_is_admin', 'new_is_admin'] as $field) {
            if (is_bool($data[$field] ?? null)) {
                $safe[$field] = $data[$field];
            }
        }
        $version = $data['version'] ?? null;
        if (is_int($version) && $version >= 1 && $version <= 9007199254740991) {
            $safe['version'] = $version;
        }

        return $safe;
    }
}
