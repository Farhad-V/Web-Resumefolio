<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\Profile;
use App\Models\Resume;
use App\Models\ResumeDraft;
use App\Models\User;
use App\Support\DomainUuid;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Ramsey\Uuid\Uuid;

class ResumeDrafts
{
    public function __construct(private ResumeMedia $media) {}

    public function owned(User $user, string $id, bool $lock = false): Resume
    {
        $resume = Resume::query()->whereKey(DomainUuid::bytes($id))->where('owner_id', $user->getKey())
            ->whereNull('deleted_at')->whereNull('archived_at')->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
        Gate::forUser($user)->authorize($lock ? 'update' : 'view', $resume);

        return $resume;
    }

    public function draft(Resume $resume, string $locale, bool $lock = false): ResumeDraft
    {
        abort_unless(in_array($locale, ['en', 'de'], true), 404);

        return ResumeDraft::query()->where('resume_id', $resume->id)->where('owner_id', $resume->owner_id)
            ->where('locale', $locale)->whereNull('deleted_at')->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
    }

    public function canTrash(ResumeDraft $draft): bool
    {
        // Keep publication and application history reachable. A PDF worker may
        // finish outside the request transaction, so protect unfinished work too.
        return ! DB::table('publication_revisions')->where('owner_id', $draft->owner_id)->where('resume_id', $draft->resume_id)->where('locale', $draft->locale)->exists()
            && ! DB::table('applications')->where('owner_id', $draft->owner_id)->where('resume_id', $draft->resume_id)->exists()
            && ! DB::table('generated_draft_pdfs')->where('owner_id', $draft->owner_id)->where('draft_id', $draft->id)->where('state', 'processing')->exists();
    }

    public function trash(User $user, SessionContext $context): array
    {
        return DB::transaction(function () use ($user, $context) {
            $actor = $this->actor($user, $context);
            $cutoff = CarbonImmutable::now('UTC')->subDays(30)->format('Y-m-d H:i:s.u');
            $page = DB::table('resume_drafts as d')->join('resumes as r', fn ($join) => $join->on('r.id', '=', 'd.resume_id')->on('r.owner_id', '=', 'd.owner_id'))
                ->where('d.owner_id', $actor->id)->whereNull('r.deleted_at')->whereNull('r.archived_at')->whereNull('d.trash_reclaimed_at')->where('d.deleted_at', '>', $cutoff)
                ->orderByDesc('d.deleted_at')->orderByDesc('d.id')->simplePaginate(20, ['d.resume_id', 'd.locale', 'd.version', 'd.deleted_at', 'r.title']);

            return ['items' => collect($page->items())->map(fn ($row) => [
                'resumeId' => (string) Uuid::fromBytes($row->resume_id), 'title' => $row->title, 'locale' => $row->locale,
                'version' => (int) $row->version, 'restoreUntil' => CarbonImmutable::parse($row->deleted_at, 'UTC')->addDays(30)->format('Y-m-d\TH:i:s.u\Z'),
            ])->all(), 'previous' => $page->previousPageUrl(), 'next' => $page->nextPageUrl()];
        });
    }

    public function changeTrash(User $user, SessionContext $context, string $id, string $locale, int $version, bool $trashed): array
    {
        return DB::transaction(function () use ($user, $context, $id, $locale, $version, $trashed) {
            $actor = $this->actor($user, $context);
            $resume = $this->owned($actor, $id, true);
            abort_unless(in_array($locale, ['en', 'de'], true), 404);
            $draft = ResumeDraft::query()->where('resume_id', $resume->id)->where('owner_id', $actor->id)->where('locale', $locale)->whereNull('trash_reclaimed_at')->lockForUpdate()->firstOrFail();
            $now = CarbonImmutable::now('UTC');
            abort_if($draft->deleted_at !== null && CarbonImmutable::parse($draft->deleted_at, 'UTC')->addDays(30)->lessThanOrEqualTo($now), 404);
            abort_unless((int) $draft->version === $version, 409, 'This draft changed. Reload the saved state.');
            if (($draft->deleted_at !== null) === $trashed) {
                return ['resumeId' => $id, 'locale' => $locale, 'version' => $version, 'trashed' => $trashed];
            }
            $this->version($draft, $version);
            abort_if($trashed && ! $this->canTrash($draft), 409, 'A draft with publication or application references, or unfinished PDF generation, cannot be moved to trash.');
            $draft->forceFill(['deleted_at' => $trashed ? $now->format('Y-m-d H:i:s.u') : null, 'version' => $version + 1])->save();
            $this->audit($actor, $draft, $trashed ? 'resume.draft_trashed' : 'resume.draft_recovered');

            return ['resumeId' => $id, 'locale' => $locale, 'version' => $version + 1, 'trashed' => $trashed];
        });
    }

    private function actor(User $user, SessionContext $context): User
    {
        $fresh = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
        abort_unless($context->admitted($fresh), 403);

        return $fresh;
    }

    private function source(User $user, int $version): Profile
    {
        $profile = Profile::query()->where('owner_id', $user->getKey())->lockForUpdate()->firstOrFail();
        abort_unless((int) $profile->version === $version, 409, 'Your profile changed. Review the current source before applying.');

        return $profile;
    }

    private function selected(Profile $profile, array $ids): array
    {
        $entries = $profile->content_json['entries'];
        abort_unless(array_diff($ids, array_column($entries, 'id')) === [], 422, 'Select entries from your current profile.');

        return array_values(array_filter($entries, fn ($entry) => in_array($entry['id'], $ids, true)));
    }

    public function create(User $user, string $title, string $locale, int $sourceVersion, array $ids, SessionContext $context, ?string $resumeId = null): string
    {
        return DB::transaction(function () use ($user, $title, $locale, $sourceVersion, $ids, $context, $resumeId) {
            $actor = $this->actor($user, $context);
            $profile = $this->source($actor, $sourceVersion);
            $entries = $this->selected($profile, $ids);
            abort_unless(in_array($locale, ['en', 'de'], true), 422);
            if ($resumeId === null) {
                abort_if(Resume::query()->where('owner_id', $actor->id)->count() >= 100, 422, 'The limit is 100 resumes.');
                $resume = new Resume;
                $resume->forceFill(['id' => Uuid::uuid7()->getBytes(), 'owner_id' => $actor->id, 'title' => $title, 'version' => 1])->save();
            } else {
                $resume = $this->owned($actor, $resumeId, true);
            }
            abort_if(ResumeDraft::query()->where('resume_id', $resume->id)->where('locale', $locale)->exists(), 409, 'This language draft already exists or is retained in trash. Open or recover the saved draft.');
            $draft = new ResumeDraft;
            $draft->forceFill(['id' => Uuid::uuid7()->getBytes(), 'resume_id' => $resume->id, 'owner_id' => $actor->id, 'locale' => $locale, 'version' => 1, 'source_profile_version' => $sourceVersion, 'content_json' => ['entries' => $entries, 'sourceEntries' => array_column($entries, 'text', 'id')]])->save();
            $this->audit($actor, $draft, 'resume.draft_created');

            return (string) Uuid::fromBytes($resume->id);
        });
    }

    public function copySaved(User $user, string $title, string $sourceId, string $locale, int $version, int $sourceVersion, SessionContext $context): string
    {
        return DB::transaction(function () use ($user, $title, $sourceId, $locale, $version, $sourceVersion, $context) {
            $actor = $this->actor($user, $context);
            $this->source($actor, $sourceVersion);
            $source = $this->draft($this->owned($actor, $sourceId, true), $locale, true);
            $this->version($source, $version);
            $id = $this->create($actor, $title, $locale, $sourceVersion, [], $context);
            $target = $this->draft($this->owned($actor, $id, true), $locale, true);
            $youtube = app(PrivateYoutube::class);
            $artifactIds = $this->media->selected($source);
            $youtubeIds = $youtube->selected($source);
            $this->media->replace($actor, $target, $artifactIds);
            $youtube->replace($actor, $target, $youtubeIds);
            $content = $source->content_json;
            if (isset($content['presentation'])) {
                $content['presentation'] = ResumePresentation::normalize($content['presentation'], $content['entries'], $artifactIds, $youtubeIds, true);
            }
            $target->forceFill(['content_json' => $content])->save();
            $this->audit($actor, $target, 'resume.draft_copied');

            return $id;
        });
    }

    public function save(User $user, string $id, string $locale, int $version, array $entries, SessionContext $context, ?array $selectedArtifactIds = null, ?array $selectedYoutubeIds = null, ?array $presentation = null): void
    {
        DB::transaction(function () use ($user, $id, $locale, $version, $entries, $context, $selectedArtifactIds, $selectedYoutubeIds, $presentation) {
            $actor = $this->actor($user, $context);
            $draft = $this->draft($this->owned($actor, $id, true), $locale, true);
            $this->version($draft, $version);
            $youtube = app(PrivateYoutube::class);
            abort_if(count($selectedArtifactIds ?? $this->media->selected($draft)) + count($selectedYoutubeIds ?? $youtube->selected($draft)) > 20, 422, 'Select up to 20 files and YouTube links in total.');
            if ($selectedArtifactIds !== null) {
                $this->media->replace($actor, $draft, $selectedArtifactIds);
            }
            if ($selectedYoutubeIds !== null) {
                $youtube->replace($actor, $draft, $selectedYoutubeIds);
            }
            $baseline = array_intersect_key($draft->content_json['sourceEntries'], array_flip(array_column($entries, 'id')));
            $content = ['entries' => $entries, 'sourceEntries' => $baseline];
            if ($presentation !== null || isset($draft->content_json['presentation'])) {
                $content['presentation'] = ResumePresentation::normalize($presentation ?? $draft->content_json['presentation'], $entries,
                    $this->media->selected($draft), $youtube->selected($draft), $presentation !== null);
            }
            $draft->forceFill(['version' => $version + 1, 'content_json' => $content])->save();
            $this->audit($actor, $draft, 'resume.draft_saved');
        });
    }

    public function apply(User $user, string $id, string $locale, int $version, int $sourceVersion, array $ids, SessionContext $context): void
    {
        DB::transaction(function () use ($user, $id, $locale, $version, $sourceVersion, $ids, $context) {
            $actor = $this->actor($user, $context);
            // Same actor -> source -> resume -> draft order as creation and profile writes.
            $profile = $this->source($actor, $sourceVersion);
            $draft = $this->draft($this->owned($actor, $id, true), $locale, true);
            $this->version($draft, $version);
            $entries = $draft->content_json['entries'];
            $source = array_column($profile->content_json['entries'], 'text', 'id');
            $baseline = $draft->content_json['sourceEntries'];
            abort_unless($ids !== [] && array_diff($ids, array_merge(array_keys($source), array_column($entries, 'id'))) === [], 422, 'Select at least one current comparison entry.');
            foreach ($entries as $entry) {
                abort_if(in_array($entry['id'], $ids, true) && (! array_key_exists($entry['id'], $baseline) || $baseline[$entry['id']] !== $entry['text']), 422, 'An independent draft override cannot be replaced by source apply. Edit that draft entry directly.');
            }
            $result = [];
            foreach ($entries as $entry) {
                if (! in_array($entry['id'], $ids, true)) {
                    $result[] = $entry;
                } elseif (array_key_exists($entry['id'], $source)) {
                    $result[] = ['id' => $entry['id'], 'text' => $source[$entry['id']]];
                }
            }
            $present = array_column($entries, 'id');
            foreach ($profile->content_json['entries'] as $entry) {
                if (in_array($entry['id'], $ids, true) && ! in_array($entry['id'], $present, true)) {
                    $result[] = $entry;
                }
            }
            abort_if(count($result) > 100, 422, 'A draft can contain up to 100 entries.');
            foreach ($ids as $entryId) {
                if (array_key_exists($entryId, $source)) {
                    $baseline[$entryId] = $source[$entryId];
                } else {
                    unset($baseline[$entryId]);
                }
            }
            $content = ['entries' => $result, 'sourceEntries' => $baseline];
            if (isset($draft->content_json['presentation'])) {
                $content['presentation'] = ResumePresentation::normalize($draft->content_json['presentation'], $result, $this->media->selected($draft), app(PrivateYoutube::class)->selected($draft), false);
            }
            $draft->forceFill(['version' => $version + 1, 'source_profile_version' => $sourceVersion, 'content_json' => $content])->save();
            $this->audit($actor, $draft, 'resume.source_applied');
        });
    }

    private function version(ResumeDraft $draft, int $version): void
    {
        abort_unless((int) $draft->version === $version && $version < 9007199254740991, 409, 'This draft changed. Reload the saved draft before trying again.');
    }

    private function audit(User $user, ResumeDraft $draft, string $event): void
    {
        DB::table('audit_events')->insert(['id' => Uuid::uuid7()->getBytes(), 'actor_id' => $user->id, 'resource_id' => $draft->id,
            'event_type' => $event, 'outcome' => 'accepted', 'metadata_json' => json_encode(['version' => (int) $draft->version, 'locale' => $draft->locale], JSON_THROW_ON_ERROR), 'occurred_at' => now()->format('Y-m-d H:i:s.u')]);
    }
}
