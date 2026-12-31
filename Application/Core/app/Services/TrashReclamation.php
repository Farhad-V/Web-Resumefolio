<?php

namespace App\Services;

use App\Models\User;
use App\Support\DomainUuid;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use stdClass;

class TrashReclamation
{
    private const TABLES = ['application' => 'applications', 'draft' => 'resume_drafts'];

    // A bounded, metadata-only inventory. Eligibility is checked again under
    // the owner lock for each individual operation; listing is not approval.
    public function candidates(User $owner, string $kind, int $limit): array
    {
        abort_unless($limit >= 1 && $limit <= 100, 422);

        return DB::table($this->table($kind))->where('owner_id', $owner->id)
            ->whereNull('trash_reclaimed_at')->where('deleted_at', '<=', CarbonImmutable::now('UTC')->subDays(30)->format('Y-m-d H:i:s.u'))
            ->orderBy('deleted_at')->orderBy('id')->limit($limit)->get(['id', 'version'])
            ->map(fn ($row) => ['id' => (string) Uuid::fromBytes($row->id), 'version' => (int) $row->version])->all();
    }

    public function inspect(User $owner, string $kind, string $id, bool $apply, ?int $expectedVersion, string $review): array
    {
        $table = $this->table($kind);
        $bytes = DomainUuid::bytes($id);

        return DB::transaction(function () use ($owner, $kind, $id, $bytes, $table, $apply, $expectedVersion, $review) {
            // All user mutations acquire the same owner lock. Do not acquire
            // capacity/global locks or perform filesystem I/O in this transaction.
            User::query()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
            $query = DB::table($table)->where('id', $bytes)->where('owner_id', $owner->id);
            $row = (clone $query)->lockForUpdate()->first();
            abort_unless($row !== null, 404);
            $result = ['kind' => $kind, 'id' => $id, 'version' => (int) $row->version];
            $now = CarbonImmutable::now('UTC');
            if ($apply && $expectedVersion !== (int) $row->version) {
                return [...$result, 'outcome' => 'stale'];
            }
            if ($row->trash_reclaimed_at !== null) {
                return [...$result, 'outcome' => 'reclaimed'];
            }
            if ($row->deleted_at === null || CarbonImmutable::parse($row->deleted_at, 'UTC')->addDays(30)->greaterThan($now)) {
                return [...$result, 'outcome' => 'held_not_due'];
            }
            $hold = $kind === 'application' ? $this->applicationHold($row) : $this->draftHold($row);
            if ($hold !== null) {
                return [...$result, 'outcome' => $hold];
            }
            if (! $apply) {
                return [...$result, 'outcome' => 'eligible'];
            }

            // Preserve a minimal tombstone: identity, owner, version, trash
            // timestamp and (for applications) operation ID prevent replay.
            if ($kind === 'application') {
                $content = [
                    'company' => '', 'opportunity_title' => '', 'cover_letter' => '',
                    'resume_id' => null, 'opportunity_url' => null, 'status' => 'preparing',
                    'offer_outcome' => null, 'next_action' => null, 'follow_up_date' => null,
                    'follow_up_timezone' => null, 'follow_up_completed_at' => null, 'material_preparation_json' => null, 'archived_at' => null,
                    'command_sha256' => str_repeat("\0", 32),
                ];
            } else {
                $this->detachDraft($row);
                $content = ['content_json' => json_encode(['entries' => [], 'sourceEntries' => []], JSON_THROW_ON_ERROR), 'source_profile_version' => null];
            }
            $stamp = $now->format('Y-m-d H:i:s.u');
            $query->update([...$content, 'trash_reclaimed_at' => $stamp, 'updated_at' => $stamp]);
            DB::table('audit_events')->insert([
                'id' => Uuid::uuid7()->getBytes(), 'actor_id' => null, 'resource_id' => $row->id,
                'event_type' => 'trash.content_reclaimed', 'outcome' => 'accepted',
                'metadata_json' => json_encode(['review' => $review, 'kind' => $kind, 'version' => (int) $row->version], JSON_THROW_ON_ERROR),
                'occurred_at' => $stamp,
            ]);

            return [...$result, 'outcome' => 'reclaimed'];
        });
    }

    private function table(string $kind): string
    {
        abort_unless(isset(self::TABLES[$kind]), 422);

        return self::TABLES[$kind];
    }

    private function applicationHold(stdClass $row): ?string
    {
        foreach (['application_progress_events', 'submission_events', 'submission_captures'] as $table) {
            if (DB::table($table)->where('application_id', $row->id)->exists()) {
                return 'held_reference';
            }
        }

        return null;
    }

    private function draftScope(string $table, stdClass $row): Builder
    {
        return DB::table($table)->where('resume_id', $row->resume_id)->where('locale', $row->locale);
    }

    private function draftHold(stdClass $row): ?string
    {
        // A linked application is not language-specific. Even withdrawn
        // publications and completed/failed PDF receipts retain history.
        if (DB::table('applications')->where('resume_id', $row->resume_id)->exists()
            || $this->draftScope('publication_revisions', $row)->exists()
            || DB::table('generated_draft_pdfs')->where('draft_id', $row->id)->exists()
            || DB::table('uploaded_draft_pdfs')->where('draft_id', $row->id)->exists()) {
            return 'held_reference';
        }

        $selections = $this->draftScope('resume_artifacts', $row);
        if ((clone $selections)->where('purpose', '!=', 'selected_media')->exists()) {
            return 'held_reference';
        }
        $ids = (clone $selections)->where('owner_id', $row->owner_id)->pluck('artifact_id')->all();
        $reservations = DB::table('artifacts')->where('owner_id', $row->owner_id)->whereIn('id', $ids)->pluck('reservation_id')->all();
        $references = DB::table('storage_references')->where('consumer_type', 'draft')->where('consumer_id', $row->id);
        $projected = (clone $references)->where('owner_id', $row->owner_id)->pluck('reservation_id')->all();
        sort($reservations, SORT_STRING);
        sort($projected, SORT_STRING);
        if ($selections->count() !== count($ids) || count($ids) !== count($reservations)
            || $references->count() !== count($projected) || $reservations !== $projected) {
            return 'held_inconsistent';
        }

        return null;
    }

    private function detachDraft(stdClass $row): void
    {
        // Only mutable selections of this expired language are detached.
        // Library objects, bytes, reservations, quota and other owners' data
        // remain unchanged; ordinary library retirement is a separate action.
        $this->draftScope('resume_artifacts', $row)->where('owner_id', $row->owner_id)->where('purpose', 'selected_media')->delete();
        DB::table('storage_references')->where('owner_id', $row->owner_id)->where('consumer_type', 'draft')->where('consumer_id', $row->id)->delete();
        DB::table('resume_youtube_links')->where('owner_id', $row->owner_id)->where('draft_id', $row->id)->delete();
        $this->draftScope('resume_download_settings', $row)->where('owner_id', $row->owner_id)->delete();
    }
}
