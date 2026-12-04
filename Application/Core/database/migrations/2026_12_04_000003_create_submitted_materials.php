<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applications', function (Blueprint $t) {
            $t->binary('id', 16, true)->primary();
            $t->binary('owner_id', 16, true);
            $t->binary('resume_id', 16, true)->nullable();
            $t->string('company');
            $t->string('opportunity_title');
            $t->string('opportunity_url', 2048)->nullable();
            $t->mediumText('cover_letter');
            $t->string('status', 16)->default('preparing');
            $t->string('offer_outcome', 8)->nullable();
            $t->string('next_action', 2048)->nullable();
            $t->date('follow_up_date')->nullable();
            $t->string('follow_up_timezone', 64)->nullable();
            $t->unsignedBigInteger('version')->default(1);
            $t->json('material_preparation_json')->nullable();
            $t->binary('operation_id', 16, true);
            $t->binary('command_sha256', 32, true);
            $t->timestamp('archived_at', 6)->nullable();
            $t->timestamp('deleted_at', 6)->nullable();
            $t->timestamps(6);
            $t->unique(['id', 'owner_id']);
            $t->unique(['owner_id', 'operation_id']);
            $t->foreign('owner_id')->references('id')->on('users')->restrictOnDelete();
            $t->foreign(['resume_id', 'owner_id'])->references(['id', 'owner_id'])->on('resumes')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE applications ADD CONSTRAINT application_state CHECK (status IN ('preparing','ready','submitted','interview','offer','rejected','withdrawn') AND (offer_outcome IS NULL OR (status = 'offer' AND offer_outcome IN ('accepted','declined'))) AND ((follow_up_date IS NULL AND follow_up_timezone IS NULL) OR (follow_up_date IS NOT NULL AND follow_up_timezone IS NOT NULL)) AND version BETWEEN 1 AND 9007199254740991)");
        Schema::create('submission_events', function (Blueprint $t) {
            $t->binary('id', 16, true)->primary();
            $t->binary('application_id', 16, true);
            $t->binary('owner_id', 16, true);
            $t->unsignedBigInteger('event_no');
            $t->timestamp('submitted_at', 6);
            $t->string('submitted_timezone', 64);
            $t->json('context_json');
            $t->json('material_json');
            $t->binary('corrects_event_id', 16, true)->nullable();
            $t->timestamp('created_at', 6);
            $t->unique(['application_id', 'event_no']);
            $t->unique(['id', 'owner_id']);
            $t->unique(['id', 'application_id', 'owner_id'], 'submission_event_scope');
            $t->foreign(['application_id', 'owner_id'])->references(['id', 'owner_id'])->on('applications')->restrictOnDelete();
            $t->foreign(['corrects_event_id', 'application_id', 'owner_id'], 'submission_correction_scope')->references(['id', 'application_id', 'owner_id'])->on('submission_events')->restrictOnDelete();
        });
        Schema::create('submission_captures', function (Blueprint $t) {
            $t->binary('id', 16, true)->primary();
            $t->binary('owner_id', 16, true);
            $t->binary('application_id', 16, true);
            $t->binary('operation_id', 16, true);
            $t->binary('command_sha256', 32, true);
            $t->json('intent_json');
            $t->string('state', 16);
            $t->binary('worker_sha256', 32, true)->nullable();
            $t->binary('event_id', 16, true)->nullable();
            $t->timestamp('reconciled_at', 6)->nullable();
            $t->timestamps(6);
            $t->unique(['id', 'owner_id']);
            $t->unique(['owner_id', 'operation_id']);
            $t->foreign(['application_id', 'owner_id'])->references(['id', 'owner_id'])->on('applications')->restrictOnDelete();
            $t->foreign(['event_id', 'owner_id'])->references(['id', 'owner_id'])->on('submission_events')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE submission_captures ADD CONSTRAINT submission_capture_state CHECK ((state = 'processing' AND worker_sha256 IS NOT NULL AND event_id IS NULL) OR (state = 'failed' AND worker_sha256 IS NULL AND event_id IS NULL) OR (state = 'complete' AND worker_sha256 IS NULL AND event_id IS NOT NULL))");
        foreach (['submission_artifacts' => 'event', 'submission_capture_artifacts' => 'capture'] as $name => $kind) {
            Schema::create($name, function (Blueprint $t) use ($kind) {
                $t->binary($kind.'_id', 16, true);
                $t->binary('owner_id', 16, true);
                $t->binary('artifact_id', 16, true);
                $t->binary('reservation_id', 16, true);
                $t->binary('sha256', 32, true);
                $t->string('purpose', 32);
                $t->unsignedInteger('position');
                $t->primary([$kind.'_id', 'purpose', 'position']);
                $t->foreign([$kind.'_id', 'owner_id'])->references(['id', 'owner_id'])->on($kind === 'event' ? 'submission_events' : 'submission_captures')->restrictOnDelete();
                $t->foreign(['artifact_id', 'owner_id'])->references(['id', 'owner_id'])->on('artifacts')->restrictOnDelete();
                $t->foreign(['reservation_id', 'owner_id'])->references(['id', 'owner_id'])->on('storage_reservations')->restrictOnDelete();
            });
        }
        Schema::create('submission_outbox', function (Blueprint $t) {
            $t->binary('capture_id', 16, true)->primary();
            $t->binary('owner_id', 16, true);
            $t->timestamp('completed_at', 6)->nullable();
            $t->timestamp('created_at', 6);
            $t->foreign(['capture_id', 'owner_id'])->references(['id', 'owner_id'])->on('submission_captures')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE storage_references DROP CHECK storage_reference_kind');
        DB::statement("ALTER TABLE storage_references ADD CONSTRAINT storage_reference_kind CHECK (consumer_type IN ('draft','publication','submission','rendition','artifact','submission_capture'))");
        Schema::table('storage_references', fn (Blueprint $t) => $t->string('consumer_type', 24)->change());
    }

    public function down(): void
    {
        if (DB::table('applications')->exists()) {
            throw new RuntimeException('Retained actual-material history must be resolved before rollback.');
        }
        foreach (['submission_outbox', 'submission_capture_artifacts', 'submission_artifacts', 'submission_captures', 'submission_events', 'applications'] as $name) {
            Schema::dropIfExists($name);
        }
        DB::statement('ALTER TABLE storage_references DROP CHECK storage_reference_kind');
        DB::statement("ALTER TABLE storage_references ADD CONSTRAINT storage_reference_kind CHECK (consumer_type IN ('draft','publication','submission','rendition','artifact'))");
    }
};
