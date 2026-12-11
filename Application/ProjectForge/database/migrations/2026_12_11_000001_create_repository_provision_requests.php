<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repository_provision_requests', function (Blueprint $t) {
            $t->binary('repository_id', 16, true)->primary();
            $t->foreign('repository_id')->references('id')->on('repositories')->restrictOnDelete();
            $t->binary('actor_id', 16, true);
            $t->foreign('actor_id')->references('id')->on('identity_actors')->restrictOnDelete();
            $t->binary('request_digest', 32, true);
            $t->binary('payload_digest', 32, true);
            $t->dateTime('created_at');
            $t->unique(['actor_id', 'request_digest']);
        });
    }

    public function down(): void
    {
        if (DB::table('repository_provision_requests')->exists()) {
            throw new RuntimeException('Reconcile retained repository provisioning requests before rollback.');
        }
        Schema::dropIfExists('repository_provision_requests');
    }
};
