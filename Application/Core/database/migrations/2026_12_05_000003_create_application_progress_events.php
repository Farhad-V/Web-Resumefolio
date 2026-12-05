<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('application_progress_events', function (Blueprint $t) {
            $t->binary('id', 16, true)->primary();
            $t->binary('application_id', 16, true);
            $t->binary('owner_id', 16, true);
            $t->binary('actor_id', 16, true);
            $t->unsignedBigInteger('version');
            $t->string('from_status', 16);
            $t->string('to_status', 16);
            $t->string('from_offer_outcome', 8)->nullable();
            $t->string('to_offer_outcome', 8)->nullable();
            $t->string('reason', 2048)->nullable();
            $t->timestamp('effective_at', 6);
            $t->timestamp('created_at', 6);
            $t->binary('operation_id', 16, true);
            $t->binary('command_sha256', 32, true);
            $t->unique(['application_id', 'version']);
            $t->unique(['owner_id', 'operation_id']);
            $t->foreign(['application_id', 'owner_id'])->references(['id', 'owner_id'])->on('applications')->restrictOnDelete();
            $t->foreign('actor_id')->references('id')->on('users')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE application_progress_events ADD CONSTRAINT progress_state CHECK (from_status IN ('preparing','ready','submitted','interview','offer','rejected','withdrawn') AND to_status IN ('preparing','ready','submitted','interview','offer','rejected','withdrawn') AND (from_offer_outcome IS NULL OR (from_status = 'offer' AND from_offer_outcome IN ('accepted','declined'))) AND (to_offer_outcome IS NULL OR (to_status = 'offer' AND to_offer_outcome IN ('accepted','declined'))) AND actor_id = owner_id AND version BETWEEN 2 AND 9007199254740991)");
        Schema::table('applications', function (Blueprint $t) {
            $t->index(['owner_id', 'follow_up_date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_progress_events');
        Schema::table('applications', fn (Blueprint $t) => $t->dropIndex(['owner_id', 'follow_up_date', 'status']));
    }
};
