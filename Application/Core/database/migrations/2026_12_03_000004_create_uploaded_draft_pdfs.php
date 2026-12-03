<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('uploaded_draft_pdfs', function (Blueprint $table) {
            $table->binary('id', 16, true)->primary();
            $table->binary('owner_id', 16, true);
            $table->binary('draft_id', 16, true);
            $table->binary('artifact_id', 16, true);
            $table->unsignedBigInteger('draft_version');
            $table->timestamp('created_at', 6);
            $table->unique(['draft_id', 'draft_version']);
            $table->foreign(['draft_id', 'owner_id'])->references(['id', 'owner_id'])->on('resume_drafts')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['artifact_id', 'owner_id'])->references(['id', 'owner_id'])->on('artifacts')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        if (DB::table('uploaded_draft_pdfs')->exists()) {
            throw new RuntimeException('Retained uploaded PDF history must be resolved before rollback.');
        }
        Schema::dropIfExists('uploaded_draft_pdfs');
    }
};
