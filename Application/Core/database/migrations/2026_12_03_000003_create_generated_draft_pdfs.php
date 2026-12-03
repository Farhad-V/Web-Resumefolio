<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generated_draft_pdfs', function (Blueprint $table) {
            $table->binary('id', 16, true)->primary();
            $table->binary('owner_id', 16, true);
            $table->binary('operation_id', 16, true);
            $table->binary('draft_id', 16, true);
            $table->unsignedBigInteger('source_version');
            $table->string('renderer', 80)->collation('ascii_bin');
            $table->json('inputs_json');
            $table->binary('input_sha256', 32, true);
            $table->binary('worker_token_hash', 32, true)->nullable();
            $table->binary('reservation_id', 16, true);
            $table->binary('artifact_id', 16, true)->nullable();
            $table->string('state', 16)->collation('ascii_bin');
            $table->timestamps(6);
            $table->unique(['owner_id', 'operation_id']);
            $table->unique('reservation_id');
            $table->unique('artifact_id');
            $table->index(['draft_id', 'created_at']);
            $table->foreign(['draft_id', 'owner_id'])->references(['id', 'owner_id'])->on('resume_drafts')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['reservation_id', 'owner_id'])->references(['id', 'owner_id'])->on('storage_reservations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['artifact_id', 'owner_id'])->references(['id', 'owner_id'])->on('artifacts')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE generated_draft_pdfs ADD CONSTRAINT draft_pdf_version_check CHECK (source_version BETWEEN 1 AND 9007199254740991)');
        DB::statement("ALTER TABLE generated_draft_pdfs ADD CONSTRAINT draft_pdf_state_check CHECK ((state = 'processing' AND worker_token_hash IS NOT NULL AND artifact_id IS NULL) OR (state = 'available' AND worker_token_hash IS NULL AND artifact_id IS NOT NULL) OR (state = 'failed' AND worker_token_hash IS NULL AND artifact_id IS NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('generated_draft_pdfs');
    }
};
