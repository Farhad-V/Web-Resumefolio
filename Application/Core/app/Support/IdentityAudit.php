<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class IdentityAudit
{
    public static function record(string $event, User $user): void
    {
        DB::table('audit_events')->insert([
            'id' => Uuid::uuid7()->getBytes(), 'actor_id' => $user->getKey(),
            'event_type' => $event, 'resource_id' => $user->getKey(),
            'outcome' => 'accepted', 'metadata_json' => '{}', 'occurred_at' => now()->format('Y-m-d H:i:s.u'),
        ]);
    }
}
