<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\User;
use App\Support\DomainUuid;
use App\Support\IdentityAudit;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use stdClass;

trait ManagesApplications
{
    private function applicationRow(User $user, string $id): stdClass
    {
        $row = DB::table('applications')->where('id', DomainUuid::bytes($id))->where('owner_id', $user->id)->whereNull('deleted_at')->lockForUpdate()->first();
        abort_unless($row !== null, 404);

        return $row;
    }

    private function resumeChoices(User $user): array
    {
        $page = DB::table('resumes')->where('owner_id', $user->id)->whereNull('deleted_at')->whereNull('archived_at')->orderByDesc('id')->simplePaginate(20, ['id', 'title'], 'resumesPage');

        return ['items' => collect($page->items())->map(fn ($row) => ['id' => (string) Uuid::fromBytes($row->id), 'title' => $row->title])->all(), 'previous' => $page->previousPageUrl(), 'next' => $page->nextPageUrl()];
    }

    public function applicationOverview(User $actor, SessionContext $context): array
    {
        return $this->locked($actor, $context, function ($global, $account, $user) {
            $page = DB::table('applications as a')->leftJoin('resumes as r', fn ($join) => $join->on('r.id', '=', 'a.resume_id')->on('r.owner_id', '=', 'a.owner_id'))
                ->where('a.owner_id', $user->id)->whereNull('a.deleted_at')->orderByDesc('a.id')->simplePaginate(20,
                    ['a.id', 'a.company', 'a.opportunity_title', 'a.resume_id', 'a.status', 'a.next_action', 'a.follow_up_date', 'a.follow_up_timezone', 'a.archived_at', 'r.title as resume_title']);

            return ['items' => collect($page->items())->map(fn ($row) => ['id' => (string) Uuid::fromBytes($row->id), 'company' => $row->company, 'opportunityTitle' => $row->opportunity_title,
                'resumeId' => $row->resume_id === null ? null : (string) Uuid::fromBytes($row->resume_id), 'resumeTitle' => $row->resume_title, 'status' => $row->status, 'nextAction' => $row->next_action,
                'followUpDate' => $row->follow_up_date, 'followUpTimezone' => $row->follow_up_timezone, 'archived' => $row->archived_at !== null])->all(),
                'previous' => $page->previousPageUrl(), 'next' => $page->nextPageUrl(), 'resumes' => $this->resumeChoices($user)];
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
