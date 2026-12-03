<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resume_download_settings', function (Blueprint $table) {
            $table->binary('resume_id', 16, true);
            $table->binary('owner_id', 16, true);
            $table->string('locale', 2)->collation('ascii_bin');
            $table->boolean('generated_enabled')->default(false);
            $table->boolean('uploaded_enabled')->default(false);
            $table->unsignedBigInteger('version')->default(1);
            $table->primary(['resume_id', 'locale']);
            $table->foreign(['resume_id', 'locale', 'owner_id'])->references(['resume_id', 'locale', 'owner_id'])->on('resume_drafts')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE resume_download_settings ADD CONSTRAINT download_settings_check CHECK (version BETWEEN 1 AND 9007199254740991 AND generated_enabled IN (0,1) AND uploaded_enabled IN (0,1))');
    }

    public function down(): void
    {
        if (DB::table('resume_download_settings')->exists()) {
            throw new RuntimeException('Saved download choices must be resolved before rollback.');
        }
        Schema::dropIfExists('resume_download_settings');
    }
};
