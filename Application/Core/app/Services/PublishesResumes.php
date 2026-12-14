<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\Artifact;
use App\Models\GeneratedPublicationPdf;
use App\Models\PublicationRevision;
use App\Models\User;
use App\Models\YoutubeLink;
use App\Support\DomainUuid;
use App\Support\IdentityAudit;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class PublishesResumes
{
    public function __construct(private ResumeDrafts $drafts, private ArtifactContent $content) {}

    private function actor(User $owner, SessionContext $context): User
    {
        $actor = User::query()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
        abort_unless($context->admitted($actor), 403);

        return $actor;
    }

    public function review(User $owner, SessionContext $context, string $id, string $locale): array
    {
        $candidate = DB::transaction(function () use ($owner, $context, $id, $locale) {
            $actor = $this->actor($owner, $context);

            return $this->candidate($actor, $id, $locale);
        });
        $this->verifyFiles($owner, $candidate);

        return DB::transaction(function () use ($owner, $context, $id, $locale, $candidate) {
            $actor = $this->actor($owner, $context);
            $current = $this->candidate($actor, $id, $locale);
            abort_unless(hash_equals($candidate['reviewToken'], $current['reviewToken']), 409, 'The selected source changed while its files were checked. Review again.');

            return $current;
        });
    }

    private function verifyFiles(User $owner, array $candidate): void
    {
        // Draft associations protect these files. Removing a selection changes the
        // guarded source version; final metadata guards reject that race.
        foreach ($candidate['snapshot']['files'] as $file) {
            $artifact = Artifact::query()->whereKey(DomainUuid::bytes($file['id']))->where('owner_id', $owner->id)->firstOrFail();
            abort_unless($artifact->state === 'usable' && $artifact->name === $file['name'] && $artifact->locale === $file['locale']
                && $artifact->detected_mime === $file['mime'] && (int) $artifact->size_bytes === $file['bytes'] && bin2hex($artifact->sha256) === $file['sha256'], 409, 'The selected file changed or is unavailable.');
            fclose($this->content->verified($artifact));
        }
    }

    private function candidate(User $actor, string $id, string $locale): array
    {
        $resume = $this->drafts->owned($actor, $id, true);
        $draft = $this->drafts->draft($resume, $locale, true);
        $live = DB::table('live_publications')->where('resume_id', $resume->id)->where('locale', $locale)->where('owner_id', $actor->id)->lockForUpdate()->first();
        $settings = app(PdfDownloadSettings::class)->summary($draft);
        $snapshot = ['schema' => 1, 'resumeId' => $id, 'title' => $resume->title, 'resumeVersion' => (int) $resume->version, 'locale' => $locale,
            'draftVersion' => (int) $draft->version, 'sourceProfileVersion' => $draft->source_profile_version === null ? null : (int) $draft->source_profile_version,
            'entries' => array_map(fn ($entry) => ['id' => $entry['id'], 'text' => $entry['text']], $draft->content_json['entries']),
            'downloadMode' => $settings['mode'], 'settingsVersion' => $settings['version'], 'generatedPdfState' => 'not_generated', 'uploadedPdfState' => 'disabled', 'files' => [], 'youtube' => []];
        if (isset($draft->content_json['presentation'])) {
            $snapshot['presentation'] = $draft->content_json['presentation'];
        }
        $selections = DB::table('resume_artifacts')->where('resume_id', $resume->id)->where('owner_id', $actor->id)->where('locale', $locale)
            ->whereIn('purpose', in_array($settings['mode'], ['uploaded', 'both'], true) ? ['selected_media', 'uploaded_pdf'] : ['selected_media'])->orderBy('purpose')->orderBy('position')->get();
        foreach ($selections as $selection) {
            $artifact = Artifact::query()->whereKey($selection->artifact_id)->where('owner_id', $actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($artifact->state === 'usable' && ($artifact->locale === null || $artifact->locale === $locale), 409, 'A selected file is unavailable or has the wrong language.');
            abort_if($selection->purpose === 'uploaded_pdf' && ($artifact->detected_mime !== 'application/pdf' || $artifact->locale !== $locale), 409);
            $snapshot['files'][] = ['id' => (string) Uuid::fromBytes($artifact->id), 'purpose' => $selection->purpose, 'position' => (int) $selection->position,
                'name' => $artifact->name, 'mime' => $artifact->detected_mime, 'locale' => $artifact->locale, 'bytes' => (int) $artifact->size_bytes, 'sha256' => bin2hex($artifact->sha256)];
            if ($selection->purpose === 'uploaded_pdf') {
                $snapshot['uploadedPdfState'] = 'available';
            }
        }
        if (in_array($settings['mode'], ['uploaded', 'both'], true) && $snapshot['uploadedPdfState'] !== 'available') {
            $snapshot['uploadedPdfState'] = 'missing';
        }
        foreach (app(PrivateYoutube::class)->selected($draft) as $linkId) {
            $link = YoutubeLink::query()->whereKey(DomainUuid::bytes($linkId))->where('owner_id', $actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($link->state === 'saved' && ($link->locale === null || $link->locale === $locale), 409, 'A selected YouTube link is unavailable.');
            $data = $link->publicData();
            $snapshot['youtube'][] = ['id' => $linkId, 'name' => $data['name'], 'url' => $data['url'], 'version' => $data['version']];
        }
        $candidate = ['snapshot' => $snapshot, 'liveVersion' => (int) ($live->version ?? 0), 'liveId' => $live === null ? null : (string) Uuid::fromBytes($live->publication_id)];
        $candidate['reviewToken'] = hash_hmac('sha256', json_encode([$actor->getAuthIdentifier(), $candidate], JSON_THROW_ON_ERROR), config('app.key'));
        $candidate['history'] = PublicationRevision::query()->where('resume_id', $resume->id)->where('owner_id', $actor->id)->where('locale', $locale)->orderByDesc('revision_no')->limit(20)
            ->get(['id', 'revision_no'])->map(fn ($row) => ['id' => (string) Uuid::fromBytes($row->id), 'revision' => (int) $row->revision_no])->all();

        return $candidate;
    }

    public function publish(User $owner, SessionContext $context, string $id, string $locale, array $command): array
    {
        $prepared = DB::transaction(function () use ($owner, $context, $id, $locale, $command) {
            $actor = $this->actor($owner, $context);
            $this->drafts->owned($actor, $id, true);
            $hash = hash('sha256', json_encode([$id, $locale, $command['reviewToken'], $command['displayName'], $command['contactMethod']], JSON_THROW_ON_ERROR), true);
            $existing = PublicationRevision::query()->where('owner_id', $actor->id)->where('operation_id', DomainUuid::bytes($command['operationId']))->lockForUpdate()->first();
            if ($existing) {
                abort_unless(hash_equals($existing->command_sha256, $hash), 409, 'This publication request already has different inputs.');

                return ['replay' => ['created' => false, 'publication' => $existing->publicData()]];
            }
            $candidate = $this->candidate($actor, $id, $locale);
            abort_unless(hash_equals($candidate['reviewToken'], $command['reviewToken']), 409, 'The reviewed draft, files, download choices or current publication changed. Review again.');

            return ['candidate' => $candidate];
        });
        if (isset($prepared['replay'])) {
            return $prepared['replay'];
        }
        $this->verifyFiles($owner, $prepared['candidate']);

        return DB::transaction(function () use ($owner, $context, $id, $locale, $command) {
            $actor = $this->actor($owner, $context);
            $this->drafts->owned($actor, $id, true);
            $hash = hash('sha256', json_encode([$id, $locale, $command['reviewToken'], $command['displayName'], $command['contactMethod']], JSON_THROW_ON_ERROR), true);
            $existing = PublicationRevision::query()->where('owner_id', $actor->id)->where('operation_id', DomainUuid::bytes($command['operationId']))->lockForUpdate()->first();
            if ($existing) {
                abort_unless(hash_equals($existing->command_sha256, $hash), 409, 'This publication request already has different inputs.');

                return ['created' => false, 'publication' => $existing->publicData()];
            }
            $candidate = $this->candidate($actor, $id, $locale);
            abort_unless(hash_equals($candidate['reviewToken'], $command['reviewToken']), 409, 'The reviewed draft, files, download choices or current publication changed. Review again.');
            $snapshot = $candidate['snapshot'];
            abort_unless(collect($snapshot['entries'])->contains(fn ($entry) => preg_match('/\S/u', $entry['text']) === 1), 422, 'Publishing requires meaningful content in at least one saved resume entry.');
            $snapshot['displayName'] = $command['displayName'];
            $snapshot['contactMethod'] = $command['contactMethod'];
            $number = (int) PublicationRevision::query()->where('resume_id', DomainUuid::bytes($id))->where('locale', $locale)->max('revision_no') + 1;
            abort_unless($number <= 9007199254740991 && $candidate['liveVersion'] < 9007199254740991, 409);
            $publication = new PublicationRevision;
            $publication->forceFill(['id' => Uuid::uuid7()->getBytes(), 'resume_id' => DomainUuid::bytes($id), 'owner_id' => $actor->id, 'locale' => $locale,
                'revision_no' => $number, 'source_draft_version' => $snapshot['draftVersion'], 'snapshot_json' => $snapshot,
                'operation_id' => DomainUuid::bytes($command['operationId']), 'command_sha256' => $hash, 'created_at' => now()])->save();
            foreach ($snapshot['files'] as $file) {
                $artifact = Artifact::query()->whereKey(DomainUuid::bytes($file['id']))->where('owner_id', $actor->id)->firstOrFail();
                DB::table('publication_artifacts')->insert(['publication_id' => $publication->id, 'owner_id' => $actor->id, 'artifact_id' => $artifact->id, 'purpose' => $file['purpose'], 'position' => $file['position']]);
                DB::table('storage_references')->insertOrIgnore(['reservation_id' => $artifact->reservation_id, 'owner_id' => $actor->id, 'consumer_type' => 'publication', 'consumer_id' => $publication->id, 'created_at' => now()]);
            }
            foreach ($snapshot['youtube'] as $position => $link) {
                DB::table('publication_youtube_links')->insert(['publication_id' => $publication->id, 'owner_id' => $actor->id, 'link_id' => DomainUuid::bytes($link['id']), 'position' => $position]);
            }
            DB::table('live_publications')->updateOrInsert(['resume_id' => $publication->resume_id, 'locale' => $locale], ['owner_id' => $actor->id, 'publication_id' => $publication->id, 'version' => $candidate['liveVersion'] + 1]);
            abort_unless($context->admitted($actor), 403);
            IdentityAudit::record('resume.publication_created', $actor, null, ['publication_id' => (string) Uuid::fromBytes($publication->id), 'revision' => $number, 'locale' => $locale]);

            return ['created' => true, 'publication' => $publication->publicData()];
        });
    }

    public function historical(User $owner, SessionContext $context, string $resumeId, string $publicationId): array
    {
        return DB::transaction(function () use ($owner, $context, $resumeId, $publicationId) {
            $actor = $this->actor($owner, $context);
            $resume = $this->drafts->owned($actor, $resumeId);

            $publication = PublicationRevision::query()->whereKey(DomainUuid::bytes($publicationId))->where('resume_id', $resume->id)->where('owner_id', $actor->id)->firstOrFail();
            $rendition = GeneratedPublicationPdf::query()->where('publication_id', $publication->id)->where('owner_id', $actor->id)->orderByDesc('created_at')->orderByDesc('id')->first();
            $attempts = GeneratedPublicationPdf::query()->where('publication_id', $publication->id)->where('owner_id', $actor->id)->orderByDesc('created_at')->orderByDesc('id')->simplePaginate(20, ['*'], 'pdfPage');

            $live = DB::table('live_publications')->where('resume_id', $resume->id)->where('locale', $publication->locale)->where('owner_id', $actor->id)->first();

            return [...$publication->publicData(), 'generatedPdf' => $rendition?->publicData(), 'liveVersion' => (int) ($live->version ?? 0),
                'pdfAttempts' => collect($attempts->items())->map(fn ($attempt) => $attempt->publicData())->all(), 'pdfAttemptPrevious' => $attempts->previousPageUrl(), 'pdfAttemptNext' => $attempts->nextPageUrl()];
        });
    }

    public function withdraw(User $owner, SessionContext $context, string $resumeId, string $publicationId, array $command): array
    {
        return DB::transaction(function () use ($owner, $context, $resumeId, $publicationId, $command) {
            $actor = $this->actor($owner, $context);
            $resume = DB::table('resumes')->where('id', DomainUuid::bytes($resumeId))->where('owner_id', $actor->id)->whereNull('deleted_at')->lockForUpdate()->first();
            abort_unless($resume !== null, 404);
            $publication = PublicationRevision::query()->whereKey(DomainUuid::bytes($publicationId))->where('resume_id', $resume->id)->where('owner_id', $actor->id)->lockForUpdate()->firstOrFail();
            $operation = DomainUuid::bytes($command['operationId']);
            $hash = hash('sha256', json_encode([$resumeId, $publicationId, (int) $command['expectedLiveVersion']], JSON_THROW_ON_ERROR), true);
            $existing = PublicationRevision::query()->where('owner_id', $actor->id)->where('withdraw_operation_id', $operation)->lockForUpdate()->first();
            if ($existing) {
                abort_unless($existing->id === $publication->id && hash_equals($existing->withdraw_command_sha256, $hash), 409, 'This withdrawal request already has different inputs.');

                return $publication->publicData();
            }
            abort_if($publication->withdrawn_at !== null, 409, 'This publication is already withdrawn. Reload its saved history.');
            $live = DB::table('live_publications')->where('resume_id', $resume->id)->where('locale', $publication->locale)->where('owner_id', $actor->id)->lockForUpdate()->first();
            abort_unless($live !== null && (int) $live->version === (int) $command['expectedLiveVersion'], 409, 'Publication state changed. Reload before withdrawing.');
            if ($live->publication_id === $publication->id) {
                abort_if($live->version >= 9007199254740991, 409);
                DB::table('live_publications')->where('resume_id', $resume->id)->where('locale', $publication->locale)->update(['version' => (int) $live->version + 1]);
            }
            $publication->forceFill(['withdrawn_at' => now(), 'withdraw_operation_id' => $operation, 'withdraw_command_sha256' => $hash])->save();
            IdentityAudit::record('resume.publication_withdrawn', $actor, null, ['publication_id' => $publicationId]);

            return $publication->publicData();
        });
    }
}
