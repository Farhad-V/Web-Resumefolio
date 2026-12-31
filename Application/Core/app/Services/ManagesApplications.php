<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\User;
use App\Support\DomainUuid;
use App\Support\IdentityAudit;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use stdClass;

trait ManagesApplications
{
    private function progressEventData(stdClass $row): array
    {
        return ['id' => (string) Uuid::fromBytes($row->id), 'version' => (int) $row->version, 'actorId' => (string) Uuid::fromBytes($row->actor_id),
            'fromStatus' => $row->from_status, 'toStatus' => $row->to_status, 'fromOfferOutcome' => $row->from_offer_outcome, 'toOfferOutcome' => $row->to_offer_outcome,
            'reason' => $row->reason, 'effectiveAt' => CarbonImmutable::parse($row->effective_at, 'UTC')->format('Y-m-d\TH:i:s.u\Z'), 'recordedAt' => CarbonImmutable::parse($row->created_at, 'UTC')->format('Y-m-d\TH:i:s.u\Z')];
    }

    public function applicationProgress(User $actor, SessionContext $context, string $id): array
    {
        return $this->locked($actor, $context, function ($global, $account, $user) use ($id) {
            $app = $this->applicationRow($user, $id);
            $page = DB::table('application_progress_events')->where('application_id', $app->id)->where('owner_id', $user->id)->orderByDesc('version')->simplePaginate(20);
            $complete = DB::table('submission_events')->where('application_id', $app->id)->where('owner_id', $user->id)->count();

            return ['id' => $id, 'company' => $app->company, 'opportunityTitle' => $app->opportunity_title, 'version' => (int) $app->version, 'status' => $app->status,
                'offerOutcome' => $app->offer_outcome, 'canChange' => $app->archived_at === null, 'materialState' => $complete > 0 ? 'recorded' : 'incomplete', 'materialCount' => $complete,
                'history' => ['items' => collect($page->items())->map(fn ($row) => $this->progressEventData($row))->all(), 'previous' => $page->previousPageUrl(), 'next' => $page->nextPageUrl()]];
        });
    }

    public function recordApplicationProgress(User $actor, SessionContext $context, string $id, array $data): array
    {
        return $this->locked($actor, $context, function ($global, $account, $user) use ($id, $data) {
            $app = $this->applicationRow($user, $id);
            $effective = empty($data['effectiveAt']) ? null : CarbonImmutable::parse($data['effectiveAt'])->utc();
            $hash = hash('sha256', json_encode([$id, (int) $data['expectedVersion'], $data['status'], $data['offerOutcome'] ?? null, $data['reason'] ?? null, $effective?->format('Y-m-d\TH:i:s.u\Z')], JSON_THROW_ON_ERROR), true);
            $existing = DB::table('application_progress_events')->where('owner_id', $user->id)->where('operation_id', DomainUuid::bytes($data['operationId']))->first();
            if ($existing) {
                abort_unless($existing->application_id === $app->id && hash_equals($existing->command_sha256, $hash), 409, 'This progress intent already has different inputs. Reload its recorded history.');

                return ['created' => false, 'event' => $this->progressEventData($existing)];
            }
            abort_unless($app->archived_at === null && (int) $app->version === (int) $data['expectedVersion'] && $app->version < 9007199254740991, 409, 'This application changed or is archived. Reload its progress before recording another event.');
            $now = CarbonImmutable::now('UTC');
            $event = Uuid::uuid7()->getBytes();
            $outcome = $data['status'] === 'offer' ? ($data['offerOutcome'] ?? null) : null;
            DB::table('application_progress_events')->insert(['id' => $event, 'application_id' => $app->id, 'owner_id' => $user->id, 'actor_id' => $user->id,
                'version' => (int) $app->version + 1, 'from_status' => $app->status, 'to_status' => $data['status'], 'from_offer_outcome' => $app->offer_outcome, 'to_offer_outcome' => $outcome,
                'reason' => $data['reason'] ?? null, 'effective_at' => ($effective ?? $now)->format('Y-m-d H:i:s.u'), 'created_at' => $now->format('Y-m-d H:i:s.u'),
                'operation_id' => DomainUuid::bytes($data['operationId']), 'command_sha256' => $hash]);
            DB::table('applications')->where('id', $app->id)->update(['status' => $data['status'], 'offer_outcome' => $outcome, 'version' => (int) $app->version + 1, 'updated_at' => $now]);
            IdentityAudit::record('application.progress_recorded', $user, null, ['application_id' => $id, 'event_id' => (string) Uuid::fromBytes($event)]);

            return ['created' => true, 'event' => $this->progressEventData(DB::table('application_progress_events')->where('id', $event)->sole())];
        });
    }

    public function completeApplicationReminder(User $actor, SessionContext $context, string $id, int $version): array
    {
        return $this->locked($actor, $context, function ($global, $account, $user) use ($id, $version) {
            $app = $this->applicationRow($user, $id);
            $now = CarbonImmutable::now('UTC');
            $state = ApplicationReminder::state($app, $now);
            abort_unless((int) $app->version === $version && $version < 9007199254740991 && in_array($state, ['overdue', 'today', 'upcoming'], true), 409, 'This reminder changed or is no longer active. Check saved application details.');
            abort_if(DB::table('submission_captures')->where('application_id', $app->id)->where('state', 'processing')->exists(), 409, 'Resolve the unfinished material capture before completing the follow-up.');
            $stamp = $now->format('Y-m-d H:i:s.u');
            DB::table('applications')->where('id', $app->id)->update(['follow_up_completed_at' => $stamp, 'version' => $version + 1, 'updated_at' => $now]);
            IdentityAudit::record('application.reminder_completed', $user, null, ['application_id' => $id, 'version' => $version + 1]);

            return ['id' => $id, 'version' => $version + 1, 'reminderState' => 'completed'];
        });
    }

    public function privateApplicationDetails(User $actor, SessionContext $context, string $id): array
    {
        return $this->locked($actor, $context, function ($global, $account, $user) use ($id) {
            $app = $this->applicationRow($user, $id);

            return ['id' => $id, 'resumeId' => $app->resume_id === null ? null : (string) Uuid::fromBytes($app->resume_id), 'company' => $app->company, 'opportunityTitle' => $app->opportunity_title,
                'version' => (int) $app->version, 'status' => $app->status, 'canCapture' => $app->archived_at === null, 'canTrash' => $this->canTrashApplication($app), 'opportunityUrl' => $app->opportunity_url, 'coverLetter' => $app->cover_letter,
                'nextAction' => $app->next_action, 'followUpDate' => $app->follow_up_date, 'followUpTimezone' => $app->follow_up_timezone, 'reminderState' => ApplicationReminder::state($app, CarbonImmutable::now('UTC'))];
        });
    }

    public function setApplicationArchived(User $actor, SessionContext $context, string $id, int $version, bool $archived): array
    {
        return $this->locked($actor, $context, function ($global, $account, $user) use ($id, $version, $archived) {
            $app = $this->applicationRow($user, $id);
            abort_unless((int) $app->version === $version, 409, 'This application changed. Reload its saved state before archiving or restoring.');
            if (($app->archived_at !== null) === $archived) {
                return ['id' => $id, 'version' => $version, 'archived' => $archived];
            }
            abort_unless($version < 9007199254740991, 409, 'The application version cannot be advanced.');
            abort_if(DB::table('submission_captures')->where('application_id', $app->id)->where('state', 'processing')->exists(), 409, 'Resolve the unfinished material capture before changing the archive state.');
            $now = now();
            DB::table('applications')->where('id', $app->id)->update(['archived_at' => $archived ? $now : null, 'version' => $version + 1, 'updated_at' => $now]);
            IdentityAudit::record($archived ? 'application.archived' : 'application.restored', $user, null, ['application_id' => $id]);

            return ['id' => $id, 'version' => $version + 1, 'archived' => $archived];
        });
    }

    private function canTrashApplication(stdClass $app): bool
    {
        // Preserve access to attributed progress, actual material and capture receipts.
        foreach (['application_progress_events', 'submission_events', 'submission_captures'] as $table) {
            if (DB::table($table)->where('application_id', $app->id)->where('owner_id', $app->owner_id)->exists()) {
                return false;
            }
        }

        return true;
    }

    public function applicationTrash(User $actor, SessionContext $context): array
    {
        return $this->locked($actor, $context, function ($global, $account, $user) {
            $cutoff = CarbonImmutable::now('UTC')->subDays(30)->format('Y-m-d H:i:s.u');
            $page = DB::table('applications')->where('owner_id', $user->id)->whereNull('trash_reclaimed_at')->where('deleted_at', '>', $cutoff)
                ->orderByDesc('deleted_at')->orderByDesc('id')->simplePaginate(20, ['id', 'company', 'opportunity_title', 'version', 'archived_at', 'deleted_at']);

            return ['items' => collect($page->items())->map(fn ($row) => [
                'id' => (string) Uuid::fromBytes($row->id), 'company' => $row->company, 'opportunityTitle' => $row->opportunity_title,
                'version' => (int) $row->version, 'archived' => $row->archived_at !== null,
                'restoreUntil' => CarbonImmutable::parse($row->deleted_at, 'UTC')->addDays(30)->format('Y-m-d\TH:i:s.u\Z'),
            ])->all(), 'previous' => $page->previousPageUrl(), 'next' => $page->nextPageUrl()];
        });
    }

    public function setApplicationTrashed(User $actor, SessionContext $context, string $id, int $version, bool $trashed): array
    {
        return $this->locked($actor, $context, function ($global, $account, $user) use ($id, $version, $trashed) {
            $app = DB::table('applications')->where('id', DomainUuid::bytes($id))->where('owner_id', $user->id)->lockForUpdate()->first();
            abort_unless($app !== null && $app->trash_reclaimed_at === null, 404);
            $now = CarbonImmutable::now('UTC');
            abort_if($app->deleted_at !== null && CarbonImmutable::parse($app->deleted_at, 'UTC')->addDays(30)->lessThanOrEqualTo($now), 404);
            abort_unless((int) $app->version === $version, 409, 'This application changed. Reload its saved state.');
            if (($app->deleted_at !== null) === $trashed) {
                return ['id' => $id, 'version' => $version, 'trashed' => $trashed];
            }
            abort_unless($version < 9007199254740991, 409, 'The application version cannot be advanced.');
            abort_if($trashed && ! $this->canTrashApplication($app), 409, 'Archive applications with progress history or material capture records instead.');
            DB::table('applications')->where('id', $app->id)->update([
                'deleted_at' => $trashed ? $now->format('Y-m-d H:i:s.u') : null, 'version' => $version + 1, 'updated_at' => $now,
            ]);
            IdentityAudit::record($trashed ? 'application.trashed' : 'application.trash_restored', $user, null, ['application_id' => $id]);

            return ['id' => $id, 'version' => $version + 1, 'trashed' => $trashed];
        });
    }

    private function applicationRow(User $user, string $id): stdClass
    {
        $row = DB::table('applications')->where('id', DomainUuid::bytes($id))->where('owner_id', $user->id)->whereNull('deleted_at')->lockForUpdate()->first();
        abort_unless($row !== null, 404);

        return $row;
    }

    private function resumeChoices(User $user, array $parameters = []): array
    {
        $page = DB::table('resumes')->where('owner_id', $user->id)->whereNull('deleted_at')->whereNull('archived_at')->orderByDesc('id')->simplePaginate(20, ['id', 'title'], 'resumesPage')->appends($parameters);

        return ['items' => collect($page->items())->map(fn ($row) => ['id' => (string) Uuid::fromBytes($row->id), 'title' => $row->title])->all(), 'previous' => $page->previousPageUrl(), 'next' => $page->nextPageUrl()];
    }

    public function applicationOverview(User $actor, SessionContext $context, array $filters): array
    {
        return $this->locked($actor, $context, function ($global, $account, $user) use ($filters) {
            $query = DB::table('applications as a')->leftJoin('resumes as r', fn ($join) => $join->on('r.id', '=', 'a.resume_id')->on('r.owner_id', '=', 'a.owner_id'))
                ->where('a.owner_id', $user->id)->whereNull('a.deleted_at');
            if ($filters['q'] !== '') {
                // Treat LIKE metacharacters as literal search text. The pattern is bound, not interpolated into SQL.
                $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($filters['q'])).'%';
                $query->where(function ($search) use ($pattern) {
                    $search->whereRaw("LOWER(a.company) LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("LOWER(a.opportunity_title) LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("LOWER(r.title) LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("LOWER(a.next_action) LIKE ? ESCAPE '!'", [$pattern]);
                });
            }
            if ($filters['status'] !== 'all') {
                $query->where('a.status', $filters['status']);
            }
            if ($filters['scope'] === 'active') {
                $query->whereNull('a.archived_at');
            } elseif ($filters['scope'] === 'archived') {
                $query->whereNotNull('a.archived_at');
            }
            if ($filters['dueBy'] !== '') {
                $query->where('a.follow_up_date', '<=', $filters['dueBy']);
            }
            if ($filters['view'] === 'reminders') {
                ApplicationReminder::pending($query)->orderBy('a.follow_up_date');
            } elseif ($filters['view'] === 'followups') {
                $query->where(fn ($followup) => $followup->whereNotNull('a.follow_up_date')->orWhereNotNull('a.next_action'))
                    ->orderByRaw('CASE WHEN a.follow_up_date IS NULL THEN 1 ELSE 0 END')->orderBy('a.follow_up_date');
            }
            $page = $query->orderByDesc('a.id')->simplePaginate(20,
                ['a.id', 'a.company', 'a.opportunity_title', 'a.resume_id', 'a.status', 'a.next_action', 'a.follow_up_date', 'a.follow_up_timezone', 'a.follow_up_completed_at', 'a.offer_outcome', 'a.archived_at', 'r.title as resume_title'])
                ->appends([...$filters, 'resumesPage' => Paginator::resolveCurrentPage('resumesPage')]);

            $now = CarbonImmutable::now('UTC');

            return ['items' => collect($page->items())->map(fn ($row) => ['id' => (string) Uuid::fromBytes($row->id), 'company' => $row->company, 'opportunityTitle' => $row->opportunity_title,
                'resumeId' => $row->resume_id === null ? null : (string) Uuid::fromBytes($row->resume_id), 'resumeTitle' => $row->resume_title, 'status' => $row->status, 'nextAction' => $row->next_action,
                'followUpDate' => $row->follow_up_date, 'followUpTimezone' => $row->follow_up_timezone, 'reminderState' => ApplicationReminder::state($row, $now), 'archived' => $row->archived_at !== null])->all(),
                'filters' => $filters, 'previous' => $page->previousPageUrl(), 'next' => $page->nextPageUrl(),
                'resumes' => $this->resumeChoices($user, [...$filters, 'page' => $page->currentPage()])];
        });
    }

    public function applicationAssociation(User $actor, SessionContext $context, string $id): array
    {
        return $this->locked($actor, $context, function ($global, $account, $user) use ($id) {
            $row = $this->applicationRow($user, $id);
            $source = $row->resume_id === null ? null : DB::table('resumes')->where('id', $row->resume_id)->where('owner_id', $user->id)->first();

            return ['id' => $id, 'company' => $row->company, 'opportunityTitle' => $row->opportunity_title, 'version' => (int) $row->version,
                'resumeId' => $row->resume_id === null ? null : (string) Uuid::fromBytes($row->resume_id), 'resumeTitle' => $source?->title,
                'canChange' => $row->archived_at === null, 'resumes' => $this->resumeChoices($user)];
        });
    }

    public function changeApplicationResume(User $actor, SessionContext $context, string $id, int $version, string $resume): void
    {
        $this->locked($actor, $context, function ($global, $account, $user) use ($id, $version, $resume) {
            $app = $this->applicationRow($user, $id);
            abort_unless($app->archived_at === null && (int) $app->version === $version && $version < 9007199254740991, 409, 'Reload this application before changing its resume.');
            $target = app(ResumeDrafts::class)->owned($user, $resume, true);
            if ($app->resume_id === $target->id) {
                return;
            }
            abort_if(DB::table('submission_captures')->where('application_id', $app->id)->where('state', 'processing')->exists(), 409, 'Resolve the unfinished material capture before changing its resume.');
            DB::table('applications')->where('id', $app->id)->update(['resume_id' => $target->id, 'version' => $version + 1, 'updated_at' => now()]);
            IdentityAudit::record('application.resume_changed', $user, null, ['application_id' => $id, 'resume_id' => $resume]);
        });
    }
}
