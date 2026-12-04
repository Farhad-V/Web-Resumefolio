<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('generated_publication_pdfs', fn (Blueprint $t) => $t->unique(['id', 'owner_id'], 'publication_pdf_identity_owner'));
        Schema::create('publication_pdf_reconciliations', function (Blueprint $t) {
            $t->binary('rendition_id', 16, true)->primary();
            $t->binary('owner_id', 16, true);
            $t->binary('reservation_id', 16, true);
            $t->binary('artifact_id', 16, true)->nullable();
            $t->binary('operation_id', 16, true);
            $t->binary('command_sha256', 32, true);
            $t->binary('review_token', 32, true);
            $t->string('phase', 24)->collation('ascii_bin');
            $t->dateTime('created_at', 6);
            $t->dateTime('completed_at', 6)->nullable();
            $t->unique(['owner_id', 'operation_id'], 'publication_pdf_reconcile_operation');
            $t->foreign(['rendition_id', 'owner_id'], 'publication_pdf_reconcile_scope')->references(['id', 'owner_id'])->on('generated_publication_pdfs')->restrictOnDelete()->restrictOnUpdate();
            $t->foreign(['reservation_id', 'owner_id'], 'publication_pdf_reconcile_reservation')->references(['id', 'owner_id'])->on('storage_reservations')->restrictOnDelete()->restrictOnUpdate();
            $t->foreign(['artifact_id', 'owner_id'], 'publication_pdf_reconcile_artifact')->references(['id', 'owner_id'])->on('artifacts')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement("ALTER TABLE publication_pdf_reconciliations ADD CONSTRAINT publication_pdf_reconcile_phase CHECK ((phase = 'fenced' AND artifact_id IS NULL AND completed_at IS NULL) OR (phase = 'released' AND artifact_id IS NULL AND completed_at IS NOT NULL) OR (phase = 'orphan_preserved' AND artifact_id IS NOT NULL AND completed_at IS NOT NULL))");
    }

    public function down(): void
    {
        if (DB::table('publication_pdf_reconciliations')->exists()) {
            throw new RuntimeException('Reconciliation receipts must be retained.');
        }
        Schema::dropIfExists('publication_pdf_reconciliations');
        Schema::table('generated_publication_pdfs', fn (Blueprint $t) => $t->dropUnique('publication_pdf_identity_owner'));
    }
};
