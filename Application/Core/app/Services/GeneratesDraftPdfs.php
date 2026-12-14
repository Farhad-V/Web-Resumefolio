<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\Artifact;
use App\Models\GeneratedDraftPdf;
use App\Models\User;
use App\Support\DomainUuid;
use App\Support\IdentityAudit;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

trait GeneratesDraftPdfs
{
    public function beginDraftPdf(User $actor, SessionContext $context, string $resumeId, string $locale, int $version, string $operationId): array
    {
        return $this->locked($actor, $context, function ($global, $account, $user) use ($resumeId, $locale, $version, $operationId, $context) {
            $drafts = app(ResumeDrafts::class);
            $resume = $drafts->owned($user, $resumeId, true);
            $draft = $drafts->draft($resume, $locale, true);
            $existing = GeneratedDraftPdf::query()->where('owner_id', $user->id)->where('operation_id', DomainUuid::bytes($operationId))->lockForUpdate()->first();
            if ($existing) {
                abort_unless($existing->draft_id === $draft->id && $existing->source_version === $version, 409, 'This generation request already has different inputs.');

                return ['created' => false, 'rendition' => $existing->publicData()];
            }
            abort_unless((int) $draft->version === $version, 409, 'The saved draft changed. Reload before generating a PDF.');
            $policy = DB::table('storage_policies')->where('id', 1)->first();
            $limit = $policy ? (json_decode($policy->file_bytes_json, true, flags: JSON_THROW_ON_ERROR)['pdf'] ?? null) : null;
            abort_unless(is_int($limit) && $limit > 0 && $limit <= config('storage_admission.file_bytes.pdf'), 503);
            $reservation = $this->reserve($user, $context, (string) Uuid::uuid7(), 'pdf', $limit);
            $inputs = ['title' => $resume->title, 'locale' => $locale, 'version' => $version, 'entries' => $draft->content_json['entries']];
            if (isset($draft->content_json['presentation'])) {
                $inputs['presentation'] = $draft->content_json['presentation'];
            }
            $token = bin2hex(random_bytes(32));
            $row = new GeneratedDraftPdf;
            $row->forceFill(['id' => Uuid::uuid7()->getBytes(), 'owner_id' => $user->id, 'operation_id' => DomainUuid::bytes($operationId), 'draft_id' => $draft->id,
                'source_version' => $version, 'renderer' => DraftPdfRenderer::IDENTITY, 'inputs_json' => $inputs,
                'input_sha256' => DraftPdfRenderer::fingerprint($inputs), 'worker_token_hash' => hash('sha256', $token, true),
                'reservation_id' => $reservation->id, 'state' => 'processing'])->save();
            IdentityAudit::record('resume.draft_pdf_requested', $user, null, ['rendition_id' => (string) Uuid::fromBytes($row->id), 'version' => $version, 'locale' => $locale]);

            return ['created' => true, 'id' => (string) Uuid::fromBytes($row->id), 'token' => $token, 'inputs' => $inputs, 'reservationId' => (string) Uuid::fromBytes($reservation->id)];
        });
    }

    public function finishDraftPdf(User $actor, ?SessionContext $context, array $receipt, ?string $artifactId): array
    {
        return $this->locked($actor, $context, function ($global, $account, $user) use ($receipt, $artifactId, $context) {
            $row = GeneratedDraftPdf::query()->whereKey(DomainUuid::bytes($receipt['id']))->where('owner_id', $user->id)->lockForUpdate()->firstOrFail();
            if ($artifactId === null && $row->state !== 'processing') {
                return $row->publicData();
            }
            abort_unless($row->state === 'processing' && is_string($row->worker_token_hash) && hash_equals($row->worker_token_hash, hash('sha256', $receipt['token'], true)), 409);
            if ($artifactId !== null) {
                abort_unless($context !== null, 403);
                abort_unless($row->renderer === DraftPdfRenderer::IDENTITY && hash_equals($row->input_sha256, DraftPdfRenderer::fingerprint($row->inputs_json))
                    && hash_equals($row->input_sha256, DraftPdfRenderer::fingerprint($receipt['inputs'])), 409, 'The captured PDF inputs changed.');
                $artifact = Artifact::query()->whereKey(DomainUuid::bytes($artifactId))->where('owner_id', $user->id)->lockForUpdate()->firstOrFail();
                abort_unless($artifact->state === 'usable' && $artifact->detected_mime === 'application/pdf' && $artifact->locale === $row->inputs_json['locale']
                    && $artifact->reservation_id === $row->reservation_id, 409);
                DB::table('storage_references')->insert(['reservation_id' => $row->reservation_id, 'owner_id' => $user->id,
                    'consumer_type' => 'rendition', 'consumer_id' => $row->id, 'created_at' => now()]);
                $row->artifact_id = $artifact->id;
            }
            $row->state = $artifactId === null ? 'failed' : 'available';
            $row->worker_token_hash = null;
            $row->save();
            IdentityAudit::record($artifactId === null ? 'resume.draft_pdf_failed' : 'resume.draft_pdf_available', $user, null, ['rendition_id' => $receipt['id'], 'version' => $row->source_version]);

            return $row->publicData();
        });
    }
}
