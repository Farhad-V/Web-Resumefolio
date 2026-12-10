<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('idempotency_records', function (Blueprint $t) {
            $t->binary('id', 16, true)->primary();
            $t->binary('actor_id', 16, true);
            $t->foreign('actor_id')->references('id')->on('identity_actors')->restrictOnDelete();
            $t->string('operation', 255)->collation('utf8mb4_bin');
            $t->binary('key_hash', 32, true);
            $t->binary('payload_hash', 32, true);
            $t->string('state', 16);
            $t->binary('resource_id', 16, true)->nullable();
            $t->unsignedSmallInteger('response_status')->nullable();
            $t->json('response_json')->nullable();
            $t->dateTime('created_at');
            $t->dateTime('expires_at');
            $t->dateTime('completed_at')->nullable();
            $t->unique(['actor_id', 'operation', 'key_hash'], 'idempotency_actor_operation_key');
            $t->index(['state', 'expires_at']);
        });
        Schema::create('issue_events', function (Blueprint $t) {
            $t->binary('id', 16, true)->primary();
            $t->binary('issue_id', 16, true);
            $t->binary('repository_id', 16, true);
            $t->foreign(['issue_id', 'repository_id'])->references(['id', 'repository_id'])->on('issues')->restrictOnDelete();
            $t->binary('actor_id', 16, true);
            $t->foreign('actor_id')->references('id')->on('identity_actors')->restrictOnDelete();
            $t->unsignedBigInteger('version');
            $t->string('event_type', 16);
            $t->dateTime('created_at');
            $t->unique(['issue_id', 'version']);
        });
    }

    public function down(): void
    {
        if (DB::table('idempotency_records')->exists() || DB::table('issue_events')->exists()) {
            throw new RuntimeException('Resolve retained issue outcomes and events before rollback.');
        }
        Schema::dropIfExists('issue_events');
        Schema::dropIfExists('idempotency_records');
    }
};
