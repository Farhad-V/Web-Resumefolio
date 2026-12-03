<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publication_revisions', function (Blueprint $table) {
            $table->binary('id', 16, true)->primary();
            $table->binary('resume_id', 16, true);
            $table->binary('owner_id', 16, true);
            $table->string('locale', 2)->collation('ascii_bin');
            $table->unsignedBigInteger('revision_no');
            $table->unsignedBigInteger('source_draft_version');
            $table->json('snapshot_json');
            $table->binary('operation_id', 16, true);
            $table->binary('command_sha256', 32, true);
            $table->timestamp('created_at', 6);
            $table->unique(['owner_id', 'operation_id']);
            $table->unique(['resume_id', 'locale', 'revision_no']);
            $table->unique(['id', 'owner_id']);
            $table->unique(['id', 'resume_id', 'locale', 'owner_id'], 'publication_scope');
            $table->foreign(['resume_id', 'locale', 'owner_id'])->references(['resume_id', 'locale', 'owner_id'])->on('resume_drafts')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE publication_revisions ADD CONSTRAINT publication_versions CHECK (revision_no BETWEEN 1 AND 9007199254740991 AND source_draft_version BETWEEN 1 AND 9007199254740991)');
        Schema::create('live_publications', function (Blueprint $table) {
            $table->binary('resume_id', 16, true);
            $table->binary('owner_id', 16, true);
            $table->string('locale', 2)->collation('ascii_bin');
            $table->binary('publication_id', 16, true);
            $table->unsignedBigInteger('version');
            $table->primary(['resume_id', 'locale']);
            $table->foreign(['publication_id', 'resume_id', 'locale', 'owner_id'], 'live_publication_scope_fk')->references(['id', 'resume_id', 'locale', 'owner_id'])->on('publication_revisions')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::create('publication_artifacts', function (Blueprint $table) {
            $table->binary('publication_id', 16, true);
            $table->binary('owner_id', 16, true);
            $table->binary('artifact_id', 16, true);
            $table->string('purpose', 32)->collation('ascii_bin');
            $table->unsignedInteger('position');
            $table->primary(['publication_id', 'artifact_id', 'purpose']);
            $table->unique(['publication_id', 'purpose', 'position'], 'publication_artifact_position');
            $table->foreign(['publication_id', 'owner_id'])->references(['id', 'owner_id'])->on('publication_revisions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['artifact_id', 'owner_id'])->references(['id', 'owner_id'])->on('artifacts')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement("ALTER TABLE publication_artifacts ADD CONSTRAINT publication_artifact_purpose CHECK (purpose IN ('selected_media','uploaded_pdf','generated_pdf'))");
        Schema::create('publication_youtube_links', function (Blueprint $table) {
            $table->binary('publication_id', 16, true);
            $table->binary('owner_id', 16, true);
            $table->binary('link_id', 16, true);
            $table->unsignedInteger('position');
            $table->primary(['publication_id', 'link_id']);
            $table->unique(['publication_id', 'position']);
            $table->foreign(['publication_id', 'owner_id'])->references(['id', 'owner_id'])->on('publication_revisions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['link_id', 'owner_id'])->references(['id', 'owner_id'])->on('youtube_links')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        if (DB::table('publication_revisions')->exists()) {
            throw new RuntimeException('Retained publication history must be resolved before rollback.');
        }
        Schema::dropIfExists('publication_youtube_links');
        Schema::dropIfExists('publication_artifacts');
        Schema::dropIfExists('live_publications');
        Schema::dropIfExists('publication_revisions');
    }
};
