<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generated_publication_pdfs', function (Blueprint $table) {
            $table->binary('id', 16, true)->primary();
            $table->binary('owner_id', 16, true);
            $table->binary('operation_id', 16, true);
            $table->binary('publication_id', 16, true);
            $table->string('renderer', 80)->collation('ascii_bin');
            $table->json('inputs_json');
            $table->binary('input_sha256', 32, true);
            $table->binary('worker_token_hash', 32, true)->nullable();
            $table->binary('reservation_id', 16, true);
            $table->binary('artifact_id', 16, true)->nullable();
            $table->string('state', 16)->collation('ascii_bin');
            $table->timestamps(6);
            $table->unique(['owner_id', 'operation_id'], 'publication_pdf_operation');
            $table->unique('reservation_id');
            $table->unique('artifact_id');
            $table->index(['publication_id', 'created_at'], 'publication_pdf_history');
            $table->foreign(['publication_id', 'owner_id'], 'publication_pdf_owner_fk')->references(['id', 'owner_id'])->on('publication_revisions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['reservation_id', 'owner_id'], 'publication_pdf_reservation_fk')->references(['id', 'owner_id'])->on('storage_reservations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['artifact_id', 'owner_id'], 'publication_pdf_artifact_fk')->references(['id', 'owner_id'])->on('artifacts')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement("ALTER TABLE generated_publication_pdfs ADD CONSTRAINT publication_pdf_state CHECK ((state = 'processing' AND worker_token_hash IS NOT NULL AND artifact_id IS NULL) OR (state = 'available' AND worker_token_hash IS NULL AND artifact_id IS NOT NULL) OR (state = 'failed' AND worker_token_hash IS NULL AND artifact_id IS NULL))");
    }

    public function down(): void
    {
        if (DB::table('generated_publication_pdfs')->exists()) {
            throw new RuntimeException('Retained publication PDF attempts must be resolved before rollback.');
        }
        Schema::dropIfExists('generated_publication_pdfs');
    }
};
