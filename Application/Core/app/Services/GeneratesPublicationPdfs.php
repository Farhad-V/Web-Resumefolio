<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\Artifact;
use App\Models\GeneratedPublicationPdf;
use App\Models\PublicationRevision;
use App\Models\User;
use App\Support\DomainUuid;
use App\Support\IdentityAudit;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

trait GeneratesPublicationPdfs
{
    private function publicationPdfTarget(User $user, string $resumeId, string $publicationId): PublicationRevision
    {
        $resume = app(ResumeDrafts::class)->owned($user, $resumeId, true);

        return PublicationRevision::query()->whereKey(DomainUuid::bytes($publicationId))->where('resume_id', $resume->id)->where('owner_id', $user->id)->lockForUpdate()->firstOrFail();
    }

    private function publicationPdfReceipt(User $user, PublicationRevision $publication, string $operationId): ?GeneratedPublicationPdf
    {
        $existing = GeneratedPublicationPdf::query()->where('owner_id', $user->id)->where('operation_id', DomainUuid::bytes($operationId))->lockForUpdate()->first();
        if ($existing) {
            abort_unless($existing->publication_id === $publication->id, 409, 'This generation request already belongs to another publication.');

            return $existing;
        }

        return GeneratedPublicationPdf::query()->where('publication_id', $publication->id)->where('owner_id', $user->id)->whereIn('state', ['processing', 'available'])->lockForUpdate()->first();
    }

    public function publicationPdfOutcome(User $actor, SessionContext $context, string $resumeId, string $publicationId, string $operationId): ?array
    {
        return $this->locked($actor, $context, function ($global, $account, $user) use ($resumeId, $publicationId, $operationId) {
            $existing = $this->publicationPdfReceipt($user, $this->publicationPdfTarget($user, $resumeId, $publicationId), $operationId);

            return $existing === null ? null : ['created' => false, 'rendition' => $existing->publicData()];
        });
    }

    public function beginPublicationPdf(User $actor, SessionContext $context, string $resumeId, string $publicationId, string $operationId, ?string $workerIdentity = null): array
    {
        return $this->locked($actor, $context, function ($global, $account, $user) use ($resumeId, $publicationId, $operationId, $context, $workerIdentity) {
            $publication = $this->publicationPdfTarget($user, $resumeId, $publicationId);
            $existing = $this->publicationPdfReceipt($user, $publication, $operationId);
            if ($existing) {
                return ['created' => false, 'rendition' => $existing->publicData()];
            }
            abort_if($publication->withdrawn_at !== null, 409, 'This publication was withdrawn. Existing private history is retained.');
            abort_unless(in_array($publication->snapshot_json['downloadMode'], ['generated', 'both'], true), 409, 'Generated PDF downloads were not selected for this publication.');
            $policy = DB::table('storage_policies')->where('id', 1)->first();
            $limit = $policy ? (json_decode($policy->file_bytes_json, true, flags: JSON_THROW_ON_ERROR)['pdf'] ?? null) : null;
            abort_unless(is_int($limit) && $limit > 0 && $limit <= config('storage_admission.file_bytes.pdf'), 503);
            $reservation = $this->reserve($user, $context, (string) Uuid::uuid7(), 'pdf', $limit);
            $snapshot = $publication->snapshot_json;
            $inputs = ['publicationId' => $publicationId, 'title' => $snapshot['title'], 'locale' => $publication->locale, 'version' => $publication->revision_no,
                'displayName' => $snapshot['displayName'], 'contactMethod' => $snapshot['contactMethod'], 'entries' => $snapshot['entries']];
            if (isset($snapshot['presentation'])) {
                $inputs['presentation'] = $snapshot['presentation'];
            }
            $token = bin2hex(random_bytes(32));
            $row = new GeneratedPublicationPdf;
            $row->forceFill(['id' => Uuid::uuid7()->getBytes(), 'owner_id' => $user->id, 'operation_id' => DomainUuid::bytes($operationId), 'publication_id' => $publication->id,
                'renderer' => PublicationPdfRenderer::IDENTITY, 'inputs_json' => $inputs, 'input_sha256' => PublicationPdfRenderer::fingerprint($inputs),
                'worker_token_hash' => hash('sha256', $token, true), 'worker_identity' => $workerIdentity, 'reservation_id' => $reservation->id, 'state' => 'processing'])->save();
            IdentityAudit::record('resume.publication_pdf_requested', $user, null, ['rendition_id' => (string) Uuid::fromBytes($row->id), 'publication_id' => $publicationId]);

            return ['created' => true, 'id' => (string) Uuid::fromBytes($row->id), 'token' => $token, 'inputs' => $inputs, 'reservationId' => (string) Uuid::fromBytes($reservation->id)];
        });
    }

    public function recoverPublicationPdf(User $actor, SessionContext $context, string $resumeId, string $publicationId, string $renditionId): array
    {
        $resolve = function (User $user) use ($resumeId, $publicationId, $renditionId) {
            $publication = $this->publicationPdfTarget($user, $resumeId, $publicationId);

            return GeneratedPublicationPdf::query()->whereKey(DomainUuid::bytes($renditionId))->where('publication_id', $publication->id)->where('owner_id', $user->id)->lockForUpdate()->firstOrFail();
        };
        $inspect = $this->locked($actor, $context, fn ($global, $account, $user) => $resolve($user));
        if ($inspect->state !== 'processing') {
            return ['rendition' => $inspect->publicData(), 'outcome' => 'already_terminal'];
        }
        abort_unless(is_string($inspect->worker_identity), 409, 'This older attempt needs operator review; worker ownership was not recorded.');
        $worker = $this->capacity->acquirePublicationPdfWorker($actor->getAuthIdentifier(), $publicationId, $inspect->worker_identity);
        try {
            return $this->locked($actor, $context, function ($global, $account, $user) use ($resolve, $worker, $publicationId, $renditionId) {
                $row = $resolve($user);
                if ($row->state !== 'processing') {
                    return ['rendition' => $row->publicData(), 'outcome' => 'already_terminal'];
                }
                abort_unless(is_string($row->worker_identity) && hash_equals($row->worker_identity, $worker['identity']), 409);
                $row->forceFill(['state' => 'failed', 'worker_token_hash' => null])->save();
                IdentityAudit::record('resume.publication_pdf_recovered', $user, null, ['rendition_id' => $renditionId, 'publication_id' => $publicationId, 'outcome' => 'abandoned_preserved']);

                return ['rendition' => $row->publicData(), 'outcome' => 'abandoned_preserved'];
            });
        } finally {
            fclose($worker['file']);
        }
    }

    public function finishPublicationPdf(User $actor, ?SessionContext $context, array $receipt, ?string $artifactId): array
    {
        return $this->locked($actor, $context, function ($global, $account, $user) use ($receipt, $artifactId, $context) {
            $row = GeneratedPublicationPdf::query()->whereKey(DomainUuid::bytes($receipt['id']))->where('owner_id', $user->id)->lockForUpdate()->firstOrFail();
            if ($artifactId === null && $row->state !== 'processing') {
                return $row->publicData();
            }
            abort_unless($row->state === 'processing' && is_string($row->worker_token_hash) && hash_equals($row->worker_token_hash, hash('sha256', $receipt['token'], true)), 409);
            if ($artifactId !== null) {
                abort_unless($context !== null, 403);
                $publication = PublicationRevision::query()->whereKey($row->publication_id)->where('owner_id', $user->id)->lockForUpdate()->firstOrFail();
                abort_if($publication->withdrawn_at !== null, 409, 'This publication was withdrawn before the PDF was attached.');
                abort_unless($row->renderer === PublicationPdfRenderer::IDENTITY && hash_equals($row->input_sha256, PublicationPdfRenderer::fingerprint($row->inputs_json))
                    && hash_equals($row->input_sha256, PublicationPdfRenderer::fingerprint($receipt['inputs'])), 409, 'The captured publication PDF inputs changed.');
                $artifact = Artifact::query()->whereKey(DomainUuid::bytes($artifactId))->where('owner_id', $user->id)->lockForUpdate()->firstOrFail();
                abort_unless($artifact->state === 'usable' && $artifact->detected_mime === 'application/pdf' && $artifact->locale === $row->inputs_json['locale']
                    && $artifact->reservation_id === $row->reservation_id, 409);
                DB::table('publication_artifacts')->insert(['publication_id' => $row->publication_id, 'owner_id' => $user->id, 'artifact_id' => $artifact->id, 'purpose' => 'generated_pdf', 'position' => 0]);
                DB::table('storage_references')->insertOrIgnore(['reservation_id' => $row->reservation_id, 'owner_id' => $user->id,
                    'consumer_type' => 'publication', 'consumer_id' => $row->publication_id, 'created_at' => now()]);
                $row->artifact_id = $artifact->id;
            }
            $row->state = $artifactId === null ? 'failed' : 'available';
            $row->worker_token_hash = null;
            $row->save();
            IdentityAudit::record($artifactId === null ? 'resume.publication_pdf_failed' : 'resume.publication_pdf_available', $user, null, ['rendition_id' => $receipt['id']]);

            return $row->publicData();
        });
    }
}
