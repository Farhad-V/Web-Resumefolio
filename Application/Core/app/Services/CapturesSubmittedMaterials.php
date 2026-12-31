<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Jobs\FinalizeSubmissionReferences;
use App\Models\Artifact;
use App\Models\User;
use App\Support\DomainUuid;
use App\Support\IdentityAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use stdClass;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/** Local, read-only byte capture. SQL receipts fence every late verifier. */
trait CapturesSubmittedMaterials
{
    public function submissionContexts(User $actor, SessionContext $context, string $resume): array
    {
        return $this->locked($actor, $context, function ($global, $account, $user) use ($resume) {
            $source = DB::table('resumes')->where('id', DomainUuid::bytes($resume))->where('owner_id', $user->id)->first();
            abort_unless($source !== null, 404);
            $page = DB::table('applications')->where('owner_id', $user->id)->where('resume_id', $source->id)->whereNull('deleted_at')->orderByDesc('id')->simplePaginate(20);

            return ['resumeId' => $resume, 'title' => $source->title, 'canCreate' => $source->archived_at === null && $source->deleted_at === null,
                'items' => collect($page->items())->map(fn ($app) => ['id' => (string) Uuid::fromBytes($app->id), 'company' => $app->company, 'opportunityTitle' => $app->opportunity_title])->all(),
                'previous' => $page->previousPageUrl(), 'next' => $page->nextPageUrl()];
        });
    }

    public function submissionWorkspace(User $actor, SessionContext $context, string $resume, string $id): array
    {
        return $this->locked($actor, $context, function ($global, $account, $user) use ($resume, $id) {
            $app = $this->submissionApplication($user, $resume, $id);
            $events = DB::table('submission_events')->where('application_id', $app->id)->where('owner_id', $user->id)->orderByDesc('event_no')->simplePaginate(20, ['*'], 'eventsPage');
            $library = Artifact::query()->where('owner_id', $user->id)->where('state', 'usable')->orderByDesc('id')->simplePaginate(20, ['*'], 'filesPage');
            $preparation = $app->material_preparation_json === null ? [] : json_decode($app->material_preparation_json, true, flags: JSON_THROW_ON_ERROR);
            $selected = array_filter([$preparation['resumeArtifactId'] ?? null, $preparation['coverLetterArtifactId'] ?? null, ...($preparation['supportingArtifactIds'] ?? [])]);
            $extra = Artifact::query()->where('owner_id', $user->id)->where('state', 'usable')->whereIn('id', array_map(fn ($value) => DomainUuid::bytes($value), $selected))->get();

            return ['id' => $id, 'resumeId' => $resume, 'company' => $app->company, 'opportunityTitle' => $app->opportunity_title, 'version' => (int) $app->version,
                'status' => $app->status, 'canCapture' => $app->archived_at === null, 'canTrash' => $this->canTrashApplication($app), 'preparation' => $preparation,
                'opportunityUrl' => $app->opportunity_url, 'coverLetter' => $app->cover_letter, 'nextAction' => $app->next_action,
                'followUpDate' => $app->follow_up_date, 'followUpTimezone' => $app->follow_up_timezone, 'reminderState' => ApplicationReminder::state($app, CarbonImmutable::now('UTC')),
                'events' => collect($events->items())->map(fn ($event) => ['id' => (string) Uuid::fromBytes($event->id), 'eventNo' => (int) $event->event_no, 'submittedAt' => $event->submitted_at])->all(),
                'eventPrevious' => $events->previousPageUrl(), 'eventNext' => $events->nextPageUrl(),
                'files' => $library->getCollection()->merge($extra)->unique('id')->map->publicData()->values()->all(),
                'filePrevious' => $library->previousPageUrl(), 'fileNext' => $library->nextPageUrl(),
                'captures' => DB::table('submission_captures')->where('application_id', $app->id)->where('owner_id', $user->id)->orderByDesc('id')->limit(20)->get()->map(fn ($row) => $this->submissionCaptureData($row))->all()];
        });
    }

    public function prepareSubmission(User $actor, SessionContext $context, string $resume, string $id, array $data): void
    {
        $this->locked($actor, $context, function ($global, $account, $user) use ($resume, $id, $data) {
            $app = $this->submissionApplication($user, $resume, $id, true);
            abort_unless((int) $app->version === $data['expectedVersion'] && $app->version < 9007199254740991, 409, 'Reload this application before saving.');
            DB::table('applications')->where('id', $app->id)->update(['material_preparation_json' => json_encode($data, JSON_THROW_ON_ERROR), 'version' => (int) $app->version + 1, 'updated_at' => now()]);
            IdentityAudit::record('submission.preparation_saved', $user, null, ['application_id' => $id]);
        });
    }

    public function updateApplicationDetails(User $actor, SessionContext $context, ?string $resume, string $id, array $data): void
    {
        $this->locked($actor, $context, function ($global, $account, $user) use ($resume, $id, $data) {
            $app = $resume === null ? $this->applicationRow($user, $id) : $this->submissionApplication($user, $resume, $id, true);
            abort_if($app->archived_at !== null, 409);
            abort_unless((int) $app->version === $data['expectedVersion'] && $app->version < 9007199254740991, 409, 'This application changed. Reload saved details before editing.');
            $sameReminder = $app->next_action === ($data['nextAction'] ?? null) && $app->follow_up_date === ($data['followUpDate'] ?? null) && $app->follow_up_timezone === ($data['followUpTimezone'] ?? null);
            DB::table('applications')->where('id', $app->id)->update(['company' => $data['company'], 'opportunity_title' => $data['opportunityTitle'],
                'opportunity_url' => $data['opportunityUrl'] ?? null, 'cover_letter' => $data['coverLetter'] ?? '', 'next_action' => $data['nextAction'] ?? null,
                'follow_up_date' => $data['followUpDate'] ?? null, 'follow_up_timezone' => $data['followUpTimezone'] ?? null,
                'follow_up_completed_at' => $sameReminder ? $app->follow_up_completed_at : null,
                'version' => (int) $app->version + 1, 'updated_at' => now()]);
            IdentityAudit::record('application.details_saved', $user, null, ['application_id' => $id]);
        });
    }

    private function submissionApplication(User $actor, string $resume, string $id, bool $write = false): stdClass
    {
        $app = DB::table('applications')->where('id', DomainUuid::bytes($id))->where('resume_id', DomainUuid::bytes($resume))
            ->where('owner_id', $actor->id)->whereNull('deleted_at')->lockForUpdate()->first();
        abort_unless($app !== null, 404);
        abort_if($write && $app->archived_at !== null, 409, 'Restore this application before editing or capturing material.');

        return $app;
    }

    public function createSubmissionContext(User $actor, SessionContext $context, ?string $resume, array $data): array
    {
        return $this->locked($actor, $context, function ($global, $account, $user) use ($resume, $data) {
            if ($resume !== null) {
                app(ResumeDrafts::class)->owned($user, $resume, true);
            }
            $hash = hash('sha256', json_encode([$resume, $data['company'], $data['opportunityTitle']], JSON_THROW_ON_ERROR), true);
            $app = DB::table('applications')->where('owner_id', $user->id)->where('operation_id', DomainUuid::bytes($data['operationId']))->first();
            if ($app) {
                abort_unless($app->deleted_at === null && hash_equals($app->command_sha256, $hash), 409);
            } else {
                $id = Uuid::uuid7()->getBytes();
                DB::table('applications')->insert(['id' => $id, 'owner_id' => $user->id, 'resume_id' => $resume === null ? null : DomainUuid::bytes($resume),
                    'company' => $data['company'], 'opportunity_title' => $data['opportunityTitle'], 'cover_letter' => '', 'status' => 'preparing', 'version' => 1,
                    'operation_id' => DomainUuid::bytes($data['operationId']), 'command_sha256' => $hash, 'created_at' => now(), 'updated_at' => now()]);
                IdentityAudit::record('submission.context_created', $user, null, ['application_id' => (string) Uuid::fromBytes($id)]);
                $app = DB::table('applications')->where('id', $id)->sole();
            }

            return ['id' => (string) Uuid::fromBytes($app->id), 'version' => (int) $app->version, 'status' => $app->status];
        });
    }

    public function reviewSubmission(User $actor, SessionContext $context, string $resume, string $id, array $data): array
    {
        return $this->locked($actor, $context, function ($global, $account, $user) use ($resume, $id, $data) {
            $app = $this->submissionApplication($user, $resume, $id, true);
            abort_unless((int) $app->version === $data['expectedVersion'], 409, 'This application changed. Review it again.');
            if (isset($data['correctsEventId'])) {
                abort_unless(DB::table('submission_events')->where('id', DomainUuid::bytes($data['correctsEventId']))->where('application_id', $app->id)->where('owner_id', $user->id)->exists(), 404);
            }
            $files = [];
            $choices = [['id' => $data['resumeArtifactId'], 'purpose' => 'resume_pdf', 'position' => 0]];
            if ($data['coverLetterKind'] === 'file') {
                $choices[] = ['id' => $data['coverLetterArtifactId'], 'purpose' => 'cover_letter', 'position' => 0];
            }
            foreach ($data['supportingArtifactIds'] as $position => $artifact) {
                $choices[] = ['id' => $artifact, 'purpose' => 'supporting_material', 'position' => $position];
            }
            abort_unless(count(array_unique(array_column($choices, 'id'))) === count($choices), 422, 'Select each file only once.');
            foreach ($choices as $choice) {
                $artifact = Artifact::query()->whereKey(DomainUuid::bytes($choice['id']))->where('owner_id', $user->id)->where('state', 'usable')->lockForUpdate()->firstOrFail();
                abort_unless($artifact->locale === null || $artifact->locale === $data['locale'], 422, 'The selected file has a different language.');
                $origin = null;
                foreach (['generated_draft_pdfs', 'generated_publication_pdfs'] as $table) {
                    $generated = DB::table($table)->where('reservation_id', $artifact->reservation_id)->where('owner_id', $user->id)->first();
                    if ($generated) {
                        abort_unless($generated->state === 'available' && $generated->artifact_id === $artifact->id, 409, 'Resolve the unfinished generated file before selecting it.');
                        $source = DB::table($table === 'generated_draft_pdfs' ? 'resume_drafts' : 'publication_revisions')->where('id', $table === 'generated_draft_pdfs' ? $generated->draft_id : $generated->publication_id)->where('owner_id', $user->id)->sole();
                        abort_unless($source->resume_id === $app->resume_id && $source->locale === $data['locale'], 422);
                        $origin = ['kind' => $table, 'id' => (string) Uuid::fromBytes($generated->id)];
                    }
                }
                if ($choice['purpose'] === 'resume_pdf') {
                    abort_unless($artifact->detected_mime === 'application/pdf' && $artifact->locale === $data['locale'], 422, 'Select an admitted resume PDF in this language.');
                    abort_unless(($data['resumeMode'] === 'generated') === ($origin !== null), 422, 'The selected resume mode does not match this file.');
                }
                $row = $this->owned($user, (string) Uuid::fromBytes($artifact->reservation_id));
                abort_unless($row->state === 'protected' && ! $row->cleanup_requested, 409);
                $files[] = [...$choice, 'reservationId' => (string) Uuid::fromBytes($artifact->reservation_id), 'sha256' => bin2hex($artifact->sha256),
                    'bytes' => (int) $artifact->size_bytes, 'name' => $artifact->name, 'mime' => $artifact->detected_mime, 'locale' => $artifact->locale,
                    'artifactVersion' => (int) $artifact->version, 'origin' => $origin];
            }
            $intent = ['ownerId' => $user->getAuthIdentifier(), 'resumeId' => $resume, 'applicationId' => $id, 'expectedVersion' => $data['expectedVersion'],
                'company' => $app->company, 'opportunityTitle' => $app->opportunity_title, 'input' => $data, 'files' => $files, 'expiresAt' => now()->addMinutes(15)->timestamp];

            return ['captureReview' => Crypt::encryptString(json_encode($intent, JSON_THROW_ON_ERROR)), 'files' => $files, 'input' => $data];
        });
    }

    public function captureSubmission(User $actor, SessionContext $context, string $resume, string $id, array $command): array
    {
        $this->cleanupBoundary();
        try {
            $intent = json_decode(Crypt::decryptString($command['captureReview']), true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            abort(422, 'Review the exact material again.');
        }
        abort_unless(is_array($intent) && $intent['ownerId'] === $actor->getAuthIdentifier() && $intent['resumeId'] === $resume && $intent['applicationId'] === $id, 404);
        $hash = hash('sha256', json_encode($intent, JSON_THROW_ON_ERROR), true);
        $worker = random_bytes(32);
        $begin = $this->locked($actor, $context, function ($global, $account, $user) use ($resume, $id, $command, $intent, $hash, $worker) {
            $app = $this->submissionApplication($user, $resume, $id, true);
            $existing = DB::table('submission_captures')->where('owner_id', $user->id)->where('operation_id', DomainUuid::bytes($command['operationId']))->lockForUpdate()->first();
            if ($existing) {
                abort_unless($existing->application_id === $app->id && hash_equals($existing->command_sha256, $hash), 409, 'This request already has different material.');

                return ['capture' => $existing, 'created' => false];
            }
            abort_unless($intent['expiresAt'] >= now()->timestamp && (int) $app->version === $intent['expectedVersion'], 409, 'Review the current application again.');
            abort_if(DB::table('submission_captures')->where('application_id', $app->id)->where('state', 'processing')->exists(), 409, 'Resolve the unfinished capture first.');
            $capture = Uuid::uuid7()->getBytes();
            $available = true;
            try {
                foreach ($intent['files'] as $file) {
                    $this->submissionArtifact($user, $file);
                }
            } catch (HttpException $failure) {
                if (! in_array($failure->getStatusCode(), [404, 409], true)) {
                    throw $failure;
                }
                $available = false;
            } catch (ModelNotFoundException) {
                $available = false;
            }
            DB::table('submission_captures')->insert(['id' => $capture, 'owner_id' => $user->id, 'application_id' => $app->id,
                'operation_id' => DomainUuid::bytes($command['operationId']), 'command_sha256' => $hash, 'intent_json' => json_encode($intent, JSON_THROW_ON_ERROR),
                'state' => $available ? 'processing' : 'failed', 'worker_sha256' => $available ? hash('sha256', $worker, true) : null, 'created_at' => now(), 'updated_at' => now()]);
            if ($available) {
                foreach ($intent['files'] as $file) {
                    DB::table('submission_capture_artifacts')->insert($this->submissionFileRow('capture', $capture, $user, $file));
                    DB::table('storage_references')->insertOrIgnore(['reservation_id' => DomainUuid::bytes($file['reservationId']), 'owner_id' => $user->id, 'consumer_type' => 'submission_capture', 'consumer_id' => $capture, 'created_at' => now()]);
                }
            } else {
                $this->submissionOutbox($user, $capture);
                IdentityAudit::record('submission.capture_failed', $user, null, ['capture_id' => (string) Uuid::fromBytes($capture)]);
            }

            return ['capture' => DB::table('submission_captures')->where('id', $capture)->sole(), 'created' => true];
        });
        $capture = $begin['capture'];
        if (! $begin['created'] || $capture->state === 'failed') {
            return ['capture' => $this->submissionCaptureData($capture), 'created' => $begin['created']];
        }
        try {
            // Provisional references have committed. Hashing never holds the ledger transaction.
            app(SubmittedMaterialVerifier::class)->verify($actor->id, $intent['files']);
            $capture = $this->locked($actor, $context, function ($global, $account, $user) use ($resume, $id, $capture, $worker, $intent) {
                $app = $this->submissionApplication($user, $resume, $id, true);
                $row = DB::table('submission_captures')->where('id', $capture->id)->lockForUpdate()->sole();
                abort_unless($row->state === 'processing' && is_string($row->worker_sha256) && hash_equals($row->worker_sha256, hash('sha256', $worker, true)), 409, 'This capture was cancelled.');
                abort_unless((int) $app->version === $intent['expectedVersion'] && $app->version < 9007199254740991, 409);
                foreach ($intent['files'] as $file) {
                    $this->submissionArtifact($user, $file);
                }
                $input = $intent['input'];
                $event = Uuid::uuid7()->getBytes();
                $number = (int) DB::table('submission_events')->where('application_id', $app->id)->max('event_no') + 1;
                abort_if($number > 9007199254740991, 409);
                $letter = $input['coverLetterKind'] === 'text' ? $input['actualCoverLetter'] : null;
                $material = ['locale' => $input['locale'], 'resumeMode' => $input['resumeMode'], 'coverLetterKind' => $input['coverLetterKind'],
                    'actualCoverLetter' => $letter, 'coverLetterSha256' => $letter === null ? null : hash('sha256', $letter), 'files' => $intent['files']];
                $eventContext = ['company' => $intent['company'], 'opportunityTitle' => $intent['opportunityTitle'], 'channel' => $input['channel'],
                    'note' => $input['contextNote'] ?? '', 'correctionReason' => $input['correctionReason'] ?? null, 'attestation' => 'owner_reported'];
                DB::table('submission_events')->insert(['id' => $event, 'application_id' => $app->id, 'owner_id' => $user->id, 'event_no' => $number,
                    'submitted_at' => CarbonImmutable::parse($input['submittedAt'])->utc()->format('Y-m-d H:i:s.u'), 'submitted_timezone' => $input['submittedTimezone'],
                    'context_json' => json_encode($eventContext, JSON_THROW_ON_ERROR), 'material_json' => json_encode($material, JSON_THROW_ON_ERROR),
                    'corrects_event_id' => isset($input['correctsEventId']) ? DomainUuid::bytes($input['correctsEventId']) : null, 'created_at' => now()]);
                foreach ($intent['files'] as $file) {
                    DB::table('submission_artifacts')->insert($this->submissionFileRow('event', $event, $user, $file));
                }
                DB::table('applications')->where('id', $app->id)->update(['version' => (int) $app->version + 1, 'updated_at' => now()]);
                DB::table('submission_captures')->where('id', $capture->id)->update(['state' => 'complete', 'worker_sha256' => null, 'event_id' => $event, 'updated_at' => now()]);
                $this->submissionOutbox($user, $capture->id);
                IdentityAudit::record('submission.captured', $user, null, ['application_id' => $id, 'event_id' => (string) Uuid::fromBytes($event)]);

                return DB::table('submission_captures')->where('id', $capture->id)->sole();
            });
        } catch (Throwable $failure) {
            // This changes only our still-current receipt, and conserves its source bytes.
            $this->locked($actor, null, function ($global, $account, $user) use ($capture, $worker) {
                $row = DB::table('submission_captures')->where('id', $capture->id)->where('owner_id', $user->id)->lockForUpdate()->sole();
                if ($row->state === 'processing' && is_string($row->worker_sha256) && hash_equals($row->worker_sha256, hash('sha256', $worker, true))) {
                    DB::table('submission_captures')->where('id', $row->id)->update(['state' => 'failed', 'worker_sha256' => null, 'updated_at' => now()]);
                    $this->submissionOutbox($user, $row->id);
                    IdentityAudit::record('submission.capture_failed', $user, null, ['capture_id' => (string) Uuid::fromBytes($row->id)]);
                }
            });
            throw $failure;
        }

        return ['capture' => $this->submissionCaptureData($capture), 'created' => true];
    }

    private function submissionArtifact(User $actor, array $file): Artifact
    {
        $artifact = Artifact::query()->whereKey(DomainUuid::bytes($file['id']))->where('owner_id', $actor->id)->lockForUpdate()->firstOrFail();
        abort_unless($artifact->state === 'usable' && (int) $artifact->version === $file['artifactVersion'] && bin2hex($artifact->sha256) === $file['sha256']
            && (int) $artifact->size_bytes === $file['bytes'] && (string) Uuid::fromBytes($artifact->reservation_id) === $file['reservationId'], 409, 'Reviewed material is no longer available.');
        $reservation = $this->owned($actor, $file['reservationId']);
        abort_unless($reservation->state === 'protected' && ! $reservation->cleanup_requested, 409);

        return $artifact;
    }

    private function submissionFileRow(string $kind, string $id, User $actor, array $file): array
    {
        return [$kind.'_id' => $id, 'owner_id' => $actor->id, 'artifact_id' => DomainUuid::bytes($file['id']), 'reservation_id' => DomainUuid::bytes($file['reservationId']),
            'sha256' => hex2bin($file['sha256']), 'purpose' => $file['purpose'], 'position' => $file['position']];
    }

    private function submissionOutbox(User $actor, string $capture): void
    {
        DB::table('submission_outbox')->insertOrIgnore(['capture_id' => $capture, 'owner_id' => $actor->id, 'created_at' => now()]);
    }

    private function submissionCaptureData(stdClass $row): array
    {
        return ['id' => (string) Uuid::fromBytes($row->id), 'state' => $row->state, 'eventId' => $row->event_id === null ? null : (string) Uuid::fromBytes($row->event_id),
            'reconciled' => $row->reconciled_at !== null, 'preparation' => $row->state === 'complete' ? null : json_decode($row->intent_json, true, flags: JSON_THROW_ON_ERROR)['input']];
    }

    public function reconcileSubmission(User $actor, SessionContext $context, string $resume, string $id, string $capture): array
    {
        return $this->locked($actor, $context, function ($global, $account, $user) use ($resume, $id, $capture) {
            $app = $this->submissionApplication($user, $resume, $id);
            $row = DB::table('submission_captures')->where('id', DomainUuid::bytes($capture))->where('application_id', $app->id)->where('owner_id', $user->id)->lockForUpdate()->first();
            abort_unless($row !== null, 404);
            if ($row->state === 'processing') {
                DB::table('submission_captures')->where('id', $row->id)->update(['state' => 'failed', 'worker_sha256' => null, 'updated_at' => now()]);
                $this->submissionOutbox($user, $row->id);
                IdentityAudit::record('submission.capture_cancelled', $user, null, ['capture_id' => $capture]);
                $row->state = 'failed';
            }
            $this->settleSubmission($user, $row);

            return $this->submissionCaptureData($row);
        });
    }

    private function settleSubmission(User $actor, stdClass $row): void
    {
        $outbox = DB::table('submission_outbox')->where('capture_id', $row->id)->lockForUpdate()->sole();
        if ($outbox->completed_at !== null) {
            return;
        }
        abort_unless(in_array($row->state, ['complete', 'failed'], true), 409);
        if ($row->state === 'complete') {
            $event = DB::table('submission_events')->where('id', $row->event_id)->where('application_id', $row->application_id)->where('owner_id', $actor->id)->sole();
            $files = DB::table('submission_artifacts')->where('event_id', $event->id)->where('owner_id', $actor->id)->get();
            abort_unless($files->count() === DB::table('submission_capture_artifacts')->where('capture_id', $row->id)->count(), 409);
            foreach ($files as $file) {
                abort_unless(DB::table('submission_capture_artifacts')->where('capture_id', $row->id)->where('artifact_id', $file->artifact_id)->where('reservation_id', $file->reservation_id)->where('sha256', $file->sha256)->where('purpose', $file->purpose)->where('position', $file->position)->exists(), 409);
                DB::table('storage_references')->insertOrIgnore(['reservation_id' => $file->reservation_id, 'owner_id' => $actor->id, 'consumer_type' => 'submission', 'consumer_id' => $event->id, 'created_at' => now()]);
            }
        } else {
            abort_unless($row->event_id === null, 409);
        }
        DB::table('storage_references')->where('owner_id', $actor->id)->where('consumer_type', 'submission_capture')->where('consumer_id', $row->id)->delete();
        DB::table('submission_captures')->where('id', $row->id)->update(['reconciled_at' => now()]);
        DB::table('submission_outbox')->where('capture_id', $row->id)->update(['completed_at' => now()]);
        IdentityAudit::record('submission.references_settled', $actor, null, ['capture_id' => (string) Uuid::fromBytes($row->id)]);
    }

    /** Trusted conservation worker; cannot admit a new capture or cancel a live receipt. */
    public function finalizeSubmissionOutbox(User $actor, string $capture): void
    {
        $this->locked($actor, null, function ($global, $account, $user) use ($capture) {
            $row = DB::table('submission_captures')->where('id', DomainUuid::bytes($capture))->where('owner_id', $user->id)->lockForUpdate()->sole();
            abort_unless($row->state !== 'processing', 409);
            $this->settleSubmission($user, $row);
        });
    }

    /** Atomic local database-queue delivery; a missing delivery can be retried safely. */
    public function dispatchSubmissionOutbox(User $actor, string $capture): bool
    {
        return $this->locked($actor, null, function ($global, $account, $user) use ($capture) {
            $row = DB::table('submission_captures')->where('id', DomainUuid::bytes($capture))->where('owner_id', $user->id)->lockForUpdate()->sole();
            $outbox = DB::table('submission_outbox')->where('capture_id', $row->id)->where('owner_id', $user->id)->lockForUpdate()->sole();
            if ($outbox->completed_at !== null || ($outbox->last_job_id !== null && DB::table('jobs')->where('id', $outbox->last_job_id)->exists())) {
                return false;
            }
            $connection = config('queue.connections.database.connection') ?? config('database.default');
            abort_unless($connection === DB::getDefaultConnection() && config('queue.connections.database.table') === 'jobs', 503, 'Submission delivery requires the local database queue.');
            $job = new FinalizeSubmissionReferences($user->getAuthIdentifier(), $capture);
            $job->onQueue('submissions');
            $job->beforeCommit();
            $jobId = app('queue')->connection('database')->push($job, '', 'submissions');
            DB::table('submission_outbox')->where('capture_id', $row->id)->update(['last_job_id' => $jobId]);

            return true;
        });
    }

    public function submissionEvent(User $actor, SessionContext $context, string $resume, string $id, string $event): array
    {
        return $this->locked($actor, $context, function ($global, $account, $user) use ($resume, $id, $event) {
            $app = $this->submissionApplication($user, $resume, $id);
            $row = DB::table('submission_events')->where('id', DomainUuid::bytes($event))->where('application_id', $app->id)->where('owner_id', $user->id)->first();
            abort_unless($row !== null, 404);

            return ['id' => $event, 'eventNo' => (int) $row->event_no, 'submittedAt' => $row->submitted_at, 'submittedTimezone' => $row->submitted_timezone,
                'context' => json_decode($row->context_json, true, flags: JSON_THROW_ON_ERROR), 'material' => json_decode($row->material_json, true, flags: JSON_THROW_ON_ERROR),
                'correctsEventId' => $row->corrects_event_id === null ? null : (string) Uuid::fromBytes($row->corrects_event_id)];
        });
    }
}
