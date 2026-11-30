<?php

namespace App\Support;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class IdentityAudit
{
    public static function record(string $event, User $user, User|Profile|null $target = null, array $metadata = []): void
    {
        DB::table('audit_events')->insert([
            'id' => Uuid::uuid7()->getBytes(), 'actor_id' => $user->getKey(),
            'event_type' => $event, 'resource_id' => ($target ?? $user)->getKey(),
            'outcome' => 'accepted', 'metadata_json' => json_encode((object) $metadata, JSON_THROW_ON_ERROR), 'occurred_at' => now()->format('Y-m-d H:i:s.u'),
        ]);
    }
}
