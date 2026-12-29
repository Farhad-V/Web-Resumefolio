<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class ApplicationDashboard
{
    public function summary(User $actor, SessionContext $context): array
    {
        return DB::transaction(function () use ($actor, $context) {
            // Recheck admission against the current owner before reading private application metadata.
            $user = User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($context->admitted($user), 403);

            $visible = DB::table('applications')->where('owner_id', $user->id)->whereNull('deleted_at');
            $active = (clone $visible)->whereNull('archived_at');
            $followups = (clone $active)->where(fn ($query) => $query->whereNotNull('follow_up_date')->orWhereNotNull('next_action'));

            $rows = (clone $followups)->orderByRaw('CASE WHEN follow_up_date IS NULL THEN 1 ELSE 0 END')
                ->orderBy('follow_up_date')->orderByDesc('id')->limit(5)
                ->get(['id', 'company', 'opportunity_title', 'status', 'next_action', 'follow_up_date', 'follow_up_timezone']);

            return [
                'activeCount' => $active->count(),
                'archivedCount' => (clone $visible)->whereNotNull('archived_at')->count(),
                'followupCount' => $followups->count(),
                'followups' => $rows->map(fn ($row) => [
                    'id' => (string) Uuid::fromBytes($row->id),
                    'company' => $row->company,
                    'opportunityTitle' => $row->opportunity_title,
                    'status' => $row->status,
                    'nextAction' => $row->next_action,
                    'followUpDate' => $row->follow_up_date,
                    'followUpTimezone' => $row->follow_up_timezone,
                ])->all(),
            ];
        });
    }
}
