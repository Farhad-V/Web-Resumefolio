<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('youtube_links', function (Blueprint $table) {
            $table->binary('id', 16, true)->primary();
            $table->binary('owner_id', 16, true);
            $table->string('video_id', 11)->collation('ascii_bin');
            $table->string('name', 120);
            $table->string('locale', 2)->nullable()->collation('ascii_bin');
            $table->string('state', 16)->collation('ascii_bin');
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamps(6);
            $table->unique(['id', 'owner_id']);
            $table->unique(['owner_id', 'video_id']);
            $table->foreign('owner_id')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement("ALTER TABLE youtube_links ADD CONSTRAINT youtube_link_bounds CHECK (state IN ('saved','retired') AND (locale IS NULL OR locale IN ('en','de')) AND version BETWEEN 1 AND 9007199254740991)");
        Schema::create('resume_youtube_links', function (Blueprint $table) {
            $table->binary('draft_id', 16, true);
            $table->binary('owner_id', 16, true);
            $table->binary('link_id', 16, true);
            $table->unsignedTinyInteger('position');
            $table->timestamps(6);
            $table->primary(['draft_id', 'link_id']);
            $table->unique(['draft_id', 'position']);
            $table->foreign(['draft_id', 'owner_id'])->references(['id', 'owner_id'])->on('resume_drafts')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['link_id', 'owner_id'])->references(['id', 'owner_id'])->on('youtube_links')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE resume_youtube_links ADD CONSTRAINT youtube_selection_position CHECK (position < 20)');
    }

    public function down(): void
    {
        if (DB::table('youtube_links')->exists()) {
            throw new RuntimeException('External link identities and associations must be preserved.');
        }
        Schema::dropIfExists('resume_youtube_links');
        Schema::dropIfExists('youtube_links');
    }
};
