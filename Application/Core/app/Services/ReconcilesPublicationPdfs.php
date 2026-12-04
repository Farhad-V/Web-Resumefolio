<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\Artifact;
use App\Models\GeneratedPublicationPdf;
use App\Models\PublicationRevision;
use App\Models\StorageReservation;
use App\Models\User;
use App\Support\DomainUuid;
use App\Support\IdentityAudit;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use stdClass;
use Throwable;

trait ReconcilesPublicationPdfs
{
    private function pdfReconciliationTarget(User $actor, string $resume, string $publication, string $rendition): GeneratedPublicationPdf
    {
        $target = $this->publicationPdfTarget($actor, $resume, $publication);

        return GeneratedPublicationPdf::query()->whereKey(DomainUuid::bytes($rendition))->where('publication_id', $target->id)->where('owner_id', $actor->id)->lockForUpdate()->firstOrFail();
    }

    private function pdfReconciliationReceipt(User $actor, GeneratedPublicationPdf $row, ?array $command): ?stdClass
    {
        $saved = DB::table('publication_pdf_reconciliations')->where('rendition_id', $row->id)->where('owner_id', $actor->id)->lockForUpdate()->first();
        if ($command !== null) {
            $operation = DomainUuid::bytes($command['operationId']);
            $other = DB::table('publication_pdf_reconciliations')->where('owner_id', $actor->id)->where('operation_id', $operation)->lockForUpdate()->first();
            abort_if($other !== null && $other->rendition_id !== $row->id, 409, 'This reconciliation request belongs to another attempt.');
            if ($saved !== null) {
                abort_unless($saved->operation_id === $operation && hash_equals($saved->command_sha256, $this->pdfReconciliationCommand($row, $command)), 409, 'This attempt already has a different reconciliation command. Reload its saved review.');
            }
        }
        abort_if($saved !== null && $saved->reservation_id !== $row->reservation_id, 409, 'Storage attribution changed. Preserve this attempt for operator review.');

        return $saved;
    }

    private function pdfReconciliationCommand(GeneratedPublicationPdf $row, array $command): string
    {
        return hash('sha256', json_encode([(string) Uuid::fromBytes($row->publication_id), (string) Uuid::fromBytes($row->id), $command['reviewToken']], JSON_THROW_ON_ERROR), true);
    }

    private function pdfReconciliationResult(User $actor, GeneratedPublicationPdf $row, stdClass $saved): array
    {
        $reservation = $this->owned($actor, (string) Uuid::fromBytes($saved->reservation_id));
        $artifact = $saved->artifact_id === null ? null : Artifact::query()->whereKey($saved->artifact_id)->where('owner_id', $actor->id)->firstOrFail();

        return ['rendition' => $row->publicData(), 'reservation' => $reservation->publicData(), 'artifact' => $artifact?->publicData(),
            'outcome' => $saved->phase === 'fenced' ? 'cleanup_pending' : $saved->phase, 'operationId' => (string) Uuid::fromBytes($saved->operation_id), 'reviewToken' => bin2hex($saved->review_token)];
    }

    public function reconcilePublicationPdf(User $actor, SessionContext $context, string $resume, string $publication, string $rendition, ?array $command = null): array
    {
        if ($command !== null) {
            $this->cleanupBoundary();
        }
        // Establish private resource ownership before touching shared processing gates.
        $terminal = $this->locked($actor, $context, function ($global, $account, $user) use ($resume, $publication, $rendition, $command) {
            $row = $this->pdfReconciliationTarget($user, $resume, $publication, $rendition);
            $saved = $this->pdfReconciliationReceipt($user, $row, $command);
            if ($saved !== null && $saved->phase !== 'fenced') {
                return $this->pdfReconciliationResult($user, $row, $saved);
            }
            if ($row->state === 'available') {
                abort_if($command !== null, 409, 'Available historical PDFs are retained.');

                return ['rendition' => $row->publicData(), 'outcome' => 'held_history', 'operationId' => null, 'reviewToken' => null, 'artifact' => null];
            }

            return null;
        });
        if ($terminal !== null) {
            return $terminal;
        }
        $held = [$this->capacity->acquirePdfProcessor()];
        try {
            array_push($held, ...$this->capacity->acquireReconciliationBarrier());
            $result = $this->locked($actor, $context, function ($global, $account, $user) use ($resume, $publication, $rendition, $command) {
                $row = $this->pdfReconciliationTarget($user, $resume, $publication, $rendition);
                $saved = $this->pdfReconciliationReceipt($user, $row, $command);
                if ($saved !== null) {
                    return $this->pdfReconciliationResult($user, $row, $saved);
                }
                $reservation = $this->owned($user, (string) Uuid::fromBytes($row->reservation_id));
                $plan = $this->pdfReconciliationPlan($user, $row, $reservation);
                $eligible = in_array($plan['outcome'], ['eligible_unadmitted', 'eligible_orphan'], true);
                $token = $eligible ? hash_hmac('sha256', json_encode([$user->getAuthIdentifier(), $publication, $rendition, $plan['evidence']], JSON_THROW_ON_ERROR), config('app.key')) : null;
                if ($command === null) {
                    return ['rendition' => $row->publicData(), 'reservation' => $reservation->publicData(), 'artifact' => $plan['artifact']?->publicData(),
                        'outcome' => $plan['outcome'], 'operationId' => $eligible ? (string) Uuid::uuid7() : null, 'reviewToken' => $token];
                }
                abort_unless($eligible && is_string($token) && hash_equals($token, $command['reviewToken']), 409, 'This review changed or contains uncertain/protected bytes. Preview it again.');
                $artifact = $plan['artifact'];
                $row->forceFill(['state' => 'failed', 'worker_token_hash' => null])->save();
                if ($artifact !== null && $plan['admission']->state === 'preparing') {
                    abort_if($artifact->version >= 9007199254740991, 409);
                    DB::table('pdf_admissions')->where('artifact_id', $artifact->id)->where('owner_id', $user->id)->update(['state' => 'failed', 'worker_token_hash' => null, 'updated_at' => now()]);
                    $artifact->forceFill(['state' => 'failed', 'version' => $artifact->version + 1])->save();
                }
                // This intent and the producer fence must commit before any unlink.
                if ($artifact === null && $reservation->state !== 'released') {
                    $this->cleanupIntent($reservation, $user, (string) Uuid::fromBytes($reservation->id), false);
                }
                DB::table('publication_pdf_reconciliations')->insert(['rendition_id' => $row->id, 'owner_id' => $user->id, 'reservation_id' => $reservation->id,
                    'artifact_id' => $artifact?->id, 'operation_id' => DomainUuid::bytes($command['operationId']), 'command_sha256' => $this->pdfReconciliationCommand($row, $command),
                    'review_token' => hex2bin($command['reviewToken']), 'phase' => $artifact === null ? 'fenced' : 'orphan_preserved', 'created_at' => now(), 'completed_at' => $artifact === null ? null : now()]);
                IdentityAudit::record('resume.publication_pdf_reconciled', $user, null, ['rendition_id' => $rendition, 'outcome' => $artifact === null ? 'cleanup_pending' : 'orphan_preserved']);

                return $this->pdfReconciliationResult($user, $row, DB::table('publication_pdf_reconciliations')->where('rendition_id', $row->id)->sole());
            });
            if ($command !== null && $result['outcome'] === 'cleanup_pending') {
                $reservation = $this->completeCleanup($actor, $context, $result['reservation']['id']);
                if ($reservation->state !== 'released') {
                    return [...$result, 'reservation' => $reservation->publicData(), 'outcome' => 'held_cleanup_uncertain'];
                }

                return $this->locked($actor, $context, function ($global, $account, $user) use ($resume, $publication, $rendition, $command) {
                    $row = $this->pdfReconciliationTarget($user, $resume, $publication, $rendition);
                    $saved = $this->pdfReconciliationReceipt($user, $row, $command);
                    abort_unless($saved !== null, 409);
                    if ($saved->phase === 'fenced') {
                        DB::table('publication_pdf_reconciliations')->where('rendition_id', $row->id)->update(['phase' => 'released', 'completed_at' => now()]);
                        IdentityAudit::record('resume.publication_pdf_cleanup_settled', $user, null, ['rendition_id' => $rendition]);
                        $saved->phase = 'released';
                    }

                    return $this->pdfReconciliationResult($user, $row, $saved);
                });
            }

            return $result;
        } finally {
            foreach ($held as $file) {
                fclose($file);
            }
        }
    }

    private function pdfReconciliationPlan(User $actor, GeneratedPublicationPdf $row, StorageReservation $reservation): array
    {
        $held = ['artifact' => null, 'admission' => null, 'evidence' => null];
        if ($row->state === 'available') {
            return [...$held, 'outcome' => 'held_history'];
        }
        if (! in_array($row->state, ['processing', 'failed'], true) || $row->artifact_id !== null || $reservation->category !== 'pdf') {
            return [...$held, 'outcome' => 'held_producer'];
        }
        try {
            $publication = PublicationRevision::query()->whereKey($row->publication_id)->where('owner_id', $actor->id)->sole();
            $snapshot = $publication->snapshot_json;
            $inputs = ['publicationId' => (string) Uuid::fromBytes($publication->id), 'title' => $snapshot['title'], 'locale' => $publication->locale, 'version' => $publication->revision_no,
                'displayName' => $snapshot['displayName'], 'contactMethod' => $snapshot['contactMethod'], 'entries' => $snapshot['entries']];
            if ($row->renderer !== PublicationPdfRenderer::IDENTITY || ! hash_equals($row->input_sha256, PublicationPdfRenderer::fingerprint($row->inputs_json))
                || ! hash_equals($row->input_sha256, PublicationPdfRenderer::fingerprint($inputs))) {
                return [...$held, 'outcome' => 'held_producer'];
            }
        } catch (Throwable) {
            return [...$held, 'outcome' => 'held_producer'];
        }
        $artifact = Artifact::query()->where('reservation_id', $reservation->id)->where('owner_id', $actor->id)->lockForUpdate()->first();
        $admission = $artifact === null ? null : DB::table('pdf_admissions')->where('artifact_id', $artifact->id)->where('owner_id', $actor->id)->lockForUpdate()->first();
        if ($artifact !== null) {
            if ($this->retirementEligibility($artifact, collect([$reservation])) !== 'eligible') {
                return [...$held, 'outcome' => 'held_reference'];
            }
            if ($admission === null || $artifact->detected_mime !== 'application/pdf' || $artifact->locale !== $inputs['locale']
                || ! (($admission->state === 'preparing' && $artifact->state === 'quarantined' && is_string($admission->worker_token_hash))
                    || ($admission->state === 'complete' && $artifact->state === 'usable') || ($admission->state === 'failed' && $artifact->state === 'failed'))
                || $reservation->state !== 'protected' || $reservation->cleanup_requested) {
                return [...$held, 'outcome' => 'held_admission'];
            }
        } elseif ($this->referenced($reservation)) {
            return [...$held, 'outcome' => 'held_reference'];
        }
        try {
            $payload = $this->capacity->inspectTemporary($reservation->temporaryKey());
        } catch (Throwable) {
            return [...$held, 'outcome' => 'held_unobservable'];
        }
        if ($payload['exists'] && (! is_string($reservation->payload_identity) || ! is_string($payload['identity']) || ! hash_equals($reservation->payload_identity, $payload['identity'])
            || $payload['bytes'] > $reservation->bytes || ($reservation->materialized_bytes > 0 && $payload['bytes'] !== $reservation->materialized_bytes)
            || $reservation->state === 'released')) {
            return [...$held, 'outcome' => 'held_unproven_payload'];
        }
        if ($artifact !== null && (! $payload['exists'] || $payload['bytes'] !== $artifact->size_bytes)) {
            return [...$held, 'outcome' => 'held_unproven_payload'];
        }
        $evidence = ['state' => $row->state, 'renderer' => $row->renderer, 'inputs' => bin2hex($row->input_sha256),
            'worker' => is_string($row->worker_token_hash) ? bin2hex($row->worker_token_hash) : null, 'identity' => is_string($row->worker_identity) ? bin2hex($row->worker_identity) : null,
            'reservation' => $reservation->publicData(), 'payload' => ['exists' => $payload['exists'], 'bytes' => $payload['bytes'], 'identity' => $payload['identity'] === null ? null : bin2hex($payload['identity'])],
            'artifact' => $artifact?->publicData(), 'sha256' => $artifact === null ? null : bin2hex($artifact->sha256), 'admission' => $admission?->state,
            'admissionWorker' => is_string($admission?->worker_token_hash) ? bin2hex($admission->worker_token_hash) : null];

        return ['artifact' => $artifact, 'admission' => $admission, 'evidence' => $evidence, 'outcome' => $artifact === null ? 'eligible_unadmitted' : 'eligible_orphan'];
    }
}
