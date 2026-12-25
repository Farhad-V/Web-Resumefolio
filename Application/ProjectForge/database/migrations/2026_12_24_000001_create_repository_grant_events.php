<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repository_grant_events', function (Blueprint $t) {
            $t->binary('id', 16, true)->primary();
            $t->binary('repository_id', 16, true);
            $t->foreign('repository_id')->references('id')->on('repositories')->restrictOnDelete();
            $t->binary('actor_id', 16, true);
            $t->foreign('actor_id')->references('id')->on('identity_actors')->restrictOnDelete();
            $t->binary('member_id', 16, true);
            $t->foreign('member_id')->references('id')->on('identity_actors')->restrictOnDelete();
            $t->string('from_role', 8)->nullable();
            $t->string('to_role', 8)->nullable();
            $t->unsignedBigInteger('version');
            $t->dateTime('created_at');
            $t->unique(['repository_id', 'version']);
        });
        DB::statement("ALTER TABLE repository_grant_events
            ADD CONSTRAINT grant_event_version_valid CHECK (version BETWEEN 2 AND 9007199254740991),
            ADD CONSTRAINT grant_event_role_valid CHECK (
                (from_role IS NULL OR from_role IN ('reader','writer'))
                AND (to_role IS NULL OR to_role IN ('reader','writer'))
                AND NOT (from_role <=> to_role))");
    }

    public function down(): void
    {
        if (DB::table('repository_grant_events')->exists()) {
            throw new RuntimeException('Retain repository grant history; reconcile before schema rollback.');
        }
        Schema::dropIfExists('repository_grant_events');
    }
};
