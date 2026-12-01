<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identity_actors', function (Blueprint $t) {
            $t->binary('id', 16, true)->primary();
            $t->string('issuer', 255)->collation('utf8mb4_bin');
            $t->uuid('core_subject')->collation('ascii_bin');
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['issuer', 'core_subject']);
        });
        Schema::create('identity_attempts', function (Blueprint $t) {
            $t->binary('state_hash', 32, true)->primary();
            $t->binary('binding_hash', 32, true)->index();
            $t->text('verifier');
            $t->dateTime('expires_at')->index();
            $t->boolean('consumed')->default(false);
            $t->dateTime('created_at');
        });
        Schema::create('identity_sessions', function (Blueprint $t) {
            $t->binary('session_hash', 32, true)->primary();
            $t->binary('actor_id', 16, true);
            $t->foreign('actor_id')->references('id')->on('identity_actors')->restrictOnDelete();
            $t->dateTime('expires_at')->index();
            $t->text('access_token');
        });
    }

    public function down(): void
    {
        if (DB::table('identity_sessions')->where('expires_at', '>', now())->exists()) {
            throw new RuntimeException('Drain Forge identity sessions before rollback.');
        }
        Schema::dropIfExists('identity_sessions');
        Schema::dropIfExists('identity_attempts');
        Schema::dropIfExists('identity_actors');
    }
};
