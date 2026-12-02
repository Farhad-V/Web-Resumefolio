<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resumes', function (Blueprint $table) {
            $table->binary('id', 16, true)->primary();
            $table->binary('owner_id', 16, true);
            $table->string('title', 120);
            $table->unsignedBigInteger('version')->default(1);
            $table->dateTime('archived_at', 6)->nullable();
            $table->dateTime('deleted_at', 6)->nullable();
            $table->timestamps(6);
            $table->unique(['id', 'owner_id']);
            $table->index(['owner_id', 'deleted_at']);
            $table->foreign('owner_id')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::create('resume_drafts', function (Blueprint $table) {
            $table->binary('id', 16, true)->primary();
            $table->binary('resume_id', 16, true);
            $table->binary('owner_id', 16, true);
            $table->string('locale', 2)->collation('ascii_bin');
            $table->unsignedBigInteger('version')->default(1);
            $table->unsignedBigInteger('source_profile_version')->nullable();
            $table->json('content_json');
            $table->dateTime('deleted_at', 6)->nullable();
            $table->timestamps(6);
            $table->unique(['resume_id', 'locale']);
            $table->unique(['id', 'owner_id']);
            $table->foreign(['resume_id', 'owner_id'])->references(['id', 'owner_id'])->on('resumes')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE resumes ADD CONSTRAINT resumes_version_check CHECK (version BETWEEN 1 AND 9007199254740991)');
        DB::statement("ALTER TABLE resume_drafts ADD CONSTRAINT resume_drafts_locale_check CHECK (locale IN ('en', 'de'))");
        DB::statement('ALTER TABLE resume_drafts ADD CONSTRAINT resume_drafts_version_check CHECK (version BETWEEN 1 AND 9007199254740991)');
        DB::statement('ALTER TABLE resume_drafts ADD CONSTRAINT resume_drafts_source_check CHECK (source_profile_version IS NULL OR source_profile_version BETWEEN 1 AND 9007199254740991)');
    }

    public function down(): void
    {
        Schema::dropIfExists('resume_drafts');
        Schema::dropIfExists('resumes');
    }
};
