<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\PublicationRevision;
use App\Models\User;
use App\Support\DomainUuid;
use App\Support\IdentityAudit;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Ramsey\Uuid\Uuid;

class PublicationShares
{
    use DeliversSharedPublicationFiles;
    use SharesPublicationYoutube;

    private function target(User $owner, SessionContext $context, string $resumeId, string $publicationId): PublicationRevision
    {
        $user = User::query()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
        abort_unless($context->admitted($user), 403);
        $resume = app(ResumeDrafts::class)->owned($user, $resumeId, true);

        return PublicationRevision::query()->whereKey(DomainUuid::bytes($publicationId))->where('resume_id', $resume->id)->where('owner_id', $user->id)->lockForUpdate()->firstOrFail();
    }

    private function ownerData(object $row): array
    {
        return ['id' => (string) Uuid::fromBytes($row->id), 'generation' => (int) $row->generation, 'state' => $row->state, 'includeFiles' => (bool) $row->files_enabled, 'includeYoutube' => (bool) $row->youtube_enabled,
            'url' => '/shared#'.Crypt::decryptString($row->token_encrypted)];
    }

    public function listing(User $owner, SessionContext $context, string $resumeId, string $publicationId): array
    {
        return DB::transaction(function () use ($owner, $context, $resumeId, $publicationId) {
            $publication = $this->target($owner, $context, $resumeId, $publicationId);

            return ['publicationId' => $publicationId, 'resumeId' => $resumeId, 'revision' => (int) $publication->revision_no, 'locale' => $publication->locale, 'withdrawn' => $publication->withdrawn_at !== null,
                'shares' => DB::table('publication_shares')->where('publication_id', $publication->id)->where('owner_id', $owner->id)->where('state', 'active')->orderBy('created_at')->get()->map(fn ($row) => $this->ownerData($row))->all()];
        });
    }

    public function create(User $owner, SessionContext $context, string $resumeId, string $publicationId, array $data): array
    {
        return DB::transaction(function () use ($owner, $context, $resumeId, $publicationId, $data) {
            $publication = $this->target($owner, $context, $resumeId, $publicationId);
            $inputs = [$publicationId, $data['password']];
            if ($data['includeFiles'] ?? false) {
                $inputs[] = true;
            }
            if ($data['includeYoutube'] ?? false) {
                $inputs[] = ['youtube' => true];
            }
            $fingerprint = hash_hmac('sha256', json_encode($inputs, JSON_THROW_ON_ERROR), config('app.key'), true);
            $existing = DB::table('publication_shares')->where('owner_id', $owner->id)->where('operation_id', DomainUuid::bytes($data['operationId']))->lockForUpdate()->first();
            if ($existing) {
                abort_unless(hash_equals($existing->command_hash, $fingerprint), 409, 'This request already has different inputs. Reload the saved shares.');

                return ['created' => false, 'share' => $this->ownerData($existing)];
            }
            abort_if($publication->withdrawn_at !== null, 409, 'This publication was withdrawn. Publish a new reviewed version to share again.');
            abort_if(DB::table('publication_shares')->where('publication_id', $publication->id)->where('state', 'active')->count() >= 20, 409, 'Disable an existing share before creating another.');
            $id = Uuid::uuid7()->getBytes();
            $token = bin2hex(random_bytes(32));
            DB::table('publication_shares')->insert(['id' => $id, 'owner_id' => $owner->id, 'resume_id' => $publication->resume_id, 'publication_id' => $publication->id,
                'operation_id' => DomainUuid::bytes($data['operationId']), 'command_hash' => $fingerprint, 'token_hash' => hash('sha256', $token, true), 'token_encrypted' => Crypt::encryptString($token),
                'password_hash' => Hash::make($data['password']), 'files_enabled' => (bool) ($data['includeFiles'] ?? false), 'youtube_enabled' => (bool) ($data['includeYoutube'] ?? false), 'generation' => 1, 'state' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            IdentityAudit::record('resume.share_created', $owner, null, ['share_id' => (string) Uuid::fromBytes($id), 'publication_id' => $publicationId,
                'files_enabled' => (bool) ($data['includeFiles'] ?? false), 'youtube_enabled' => (bool) ($data['includeYoutube'] ?? false)]);

            return ['created' => true, 'share' => $this->ownerData(DB::table('publication_shares')->where('id', $id)->sole())];
        });
    }

    public function change(User $owner, SessionContext $context, string $resumeId, string $publicationId, string $shareId, array $data): array
    {
        return DB::transaction(function () use ($owner, $context, $resumeId, $publicationId, $shareId, $data) {
            $publication = $this->target($owner, $context, $resumeId, $publicationId);
            $row = DB::table('publication_shares')->where('id', DomainUuid::bytes($shareId))->where('owner_id', $owner->id)->where('publication_id', $publication->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $row->generation === (int) $data['expectedGeneration'] && $row->generation < 9007199254740991, 409, 'The share changed. Reload before trying again.');
            abort_unless($row->state === 'active', 409, 'This share is disabled. Create a new share explicitly.');
            $values = ['generation' => (int) $row->generation + 1, 'updated_at' => now()];
            if ($data['action'] === 'disable') {
                $values['state'] = 'disabled';
            } else {
                $values['password_hash'] = Hash::make($data['password']);
            }
            DB::table('publication_shares')->where('id', $row->id)->update($values);
            IdentityAudit::record('resume.share_changed', $owner, null, ['share_id' => $shareId, 'action' => $data['action'], 'generation' => $values['generation']]);

            return $this->ownerData(DB::table('publication_shares')->where('id', $row->id)->sole());
        });
    }

    // Both admission and subsequent reads lock the owner before the share, matching owner changes.
    private function viewerRow(object $hint): object
    {
        $owner = User::query()->whereKey($hint->owner_id)->lockForUpdate()->firstOrFail();
        abort_unless($owner->state === 'active', 403);
        $resume = DB::table('resumes')->where('id', $hint->resume_id)->where('owner_id', $owner->id)->lockForUpdate()->firstOrFail();
        abort_unless($resume->deleted_at === null && $resume->archived_at === null, 403);
        $publication = PublicationRevision::query()->whereKey($hint->publication_id)->where('resume_id', $resume->id)->where('owner_id', $owner->id)->lockForUpdate()->firstOrFail();
        abort_if($publication->withdrawn_at !== null, 403);
        $row = DB::table('publication_shares')->where('id', $hint->id)->where('publication_id', $publication->id)->where('owner_id', $owner->id)->lockForUpdate()->firstOrFail();
        abort_unless($row->state === 'active', 403);

        return $row;
    }

    public function admit(string $token, string $password): ?array
    {
        $hint = DB::table('publication_shares')->where('token_hash', hash('sha256', $token, true))->first();
        if (! $hint) {
            return null;
        }

        return DB::transaction(function () use ($hint, $password) {
            $row = $this->viewerRow($hint);
            if (! Hash::check($password, $row->password_hash)) {
                return null;
            }

            return ['id' => (string) Uuid::fromBytes($row->id), 'generation' => (int) $row->generation, 'startedAt' => now()->timestamp, 'lastSeenAt' => now()->timestamp];
        });
    }

    public function view(array $proof): array
    {
        return $this->withViewer($proof, function ($row, $publication) {
            $snapshot = $publication->snapshot_json;

            $presentation = null;
            if (isset($snapshot['presentation'])) {
                $mediaIds = array_column(array_values(array_filter($snapshot['files'], fn ($file) => $file['purpose'] === 'selected_media'
                    && ($file['mime'] !== 'application/pdf' || ResumePresentation::pdfEvidence($snapshot, $file['id'])))), 'id');
                $youtubeIds = array_column($snapshot['youtube'], 'id');
                $entryIds = array_column($snapshot['entries'], 'id');
                $presentation = ['template' => $snapshot['presentation']['template'], 'sections' => array_map(function ($section) use ($row, $mediaIds, $youtubeIds, $entryIds) {
                    return ['entryIndex' => array_search($section['entryId'], $entryIds, true), 'heading' => $section['heading'], 'kind' => $section['kind'],
                        'fileIndexes' => $row->files_enabled ? array_values(array_filter(array_map(fn ($id) => array_search($id, $mediaIds, true), $section['artifactIds']), fn ($index) => $index !== false)) : [],
                        'youtubeIndexes' => $row->youtube_enabled ? array_values(array_filter(array_map(fn ($id) => array_search($id, $youtubeIds, true), $section['youtubeIds']), fn ($index) => $index !== false)) : []];
                }, $snapshot['presentation']['sections'])];
            }

            return ['title' => $snapshot['title'], 'locale' => $snapshot['locale'], 'revision' => (int) $publication->revision_no,
                'displayName' => $snapshot['displayName'], 'contactMethod' => $snapshot['contactMethod'], 'entries' => array_map(fn ($entry) => ['text' => $entry['text']], $snapshot['entries']),
                ...($presentation === null ? [] : ['presentation' => $presentation]),
                ...($row->files_enabled ? ['files' => $this->sharedFiles($publication), 'downloads' => $this->sharedDownloads($publication)] : []),
                ...($row->youtube_enabled ? ['youtube' => $this->sharedYoutube($publication, $row)] : [])];
        });
    }

    private function withViewer(array $proof, \Closure $resolve): mixed
    {
        $time = now()->timestamp;
        abort_unless(isset($proof['id'], $proof['generation'], $proof['startedAt'], $proof['lastSeenAt']) && is_string($proof['id'])
            && is_int($proof['startedAt']) && is_int($proof['lastSeenAt']) && $proof['startedAt'] > 0 && $proof['lastSeenAt'] > 0
            && $proof['startedAt'] <= $time && $proof['lastSeenAt'] <= $time && $time - $proof['startedAt'] < 28800 && $time - $proof['lastSeenAt'] < 1800, 403);

        return DB::transaction(function () use ($proof, $resolve) {
            $hint = DB::table('publication_shares')->where('id', DomainUuid::bytes($proof['id']))->firstOrFail();
            $row = $this->viewerRow($hint);
            abort_unless($proof['generation'] === (int) $row->generation, 403);
            $publication = PublicationRevision::query()->whereKey($row->publication_id)->sole();

            return $resolve($row, $publication);
        });
    }
}
