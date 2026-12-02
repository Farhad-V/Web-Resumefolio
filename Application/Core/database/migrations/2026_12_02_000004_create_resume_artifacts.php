<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resume_drafts', fn (Blueprint $table) => $table->unique(['resume_id', 'locale', 'owner_id'], 'draft_locale_owner'));
        Schema::create('resume_artifacts', function (Blueprint $table) {
            $table->binary('resume_id', 16, true);
            $table->binary('owner_id', 16, true);
            $table->binary('artifact_id', 16, true);
            $table->string('locale', 2)->collation('ascii_bin');
            $table->string('purpose', 32)->collation('ascii_bin');
            $table->unsignedInteger('position');
            $table->timestamps(6);
            $table->primary(['resume_id', 'locale', 'purpose', 'position']);
            $table->unique(['resume_id', 'locale', 'purpose', 'artifact_id'], 'resume_artifact_once');
            $table->foreign(['resume_id', 'locale', 'owner_id'])->references(['resume_id', 'locale', 'owner_id'])->on('resume_drafts')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['artifact_id', 'owner_id'])->references(['id', 'owner_id'])->on('artifacts')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement("ALTER TABLE resume_artifacts ADD CONSTRAINT resume_artifact_purpose CHECK (purpose IN ('selected_media','uploaded_pdf','generated_pdf'))");
        DB::statement("ALTER TABLE resume_artifacts ADD CONSTRAINT resume_artifact_locale CHECK (locale IN ('en','de'))");
    }

    public function down(): void
    {
        if (DB::table('resume_artifacts')->exists()) {
            throw new RuntimeException('Resume artifact selections must be safely retired before rollback.');
        }
        Schema::dropIfExists('resume_artifacts');
        Schema::table('resume_drafts', fn (Blueprint $table) => $table->dropUnique('draft_locale_owner'));
    }
};
