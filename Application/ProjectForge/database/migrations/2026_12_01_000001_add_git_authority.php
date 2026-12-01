<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repositories', function (Blueprint $t) {
            $t->binary('id', 16, true)->primary();
            $t->binary('owner_id', 16, true);
            $t->foreign('owner_id')->references('id')->on('identity_actors')->restrictOnDelete();
            $t->string('display_name');
            $t->string('storage_key')->unique();
            $t->string('state', 16);
            $t->unsignedBigInteger('next_issue_no')->default(1);
            $t->unsignedBigInteger('version')->default(1);
            $t->timestamps();
            $t->index(['owner_id', 'state']);
        });
        Schema::create('repository_grants', function (Blueprint $t) {
            $t->binary('repository_id', 16, true);
            $t->binary('user_id', 16, true);
            $t->string('role', 8);
            $t->primary(['repository_id', 'user_id']);
            $t->foreign('repository_id')->references('id')->on('repositories')->restrictOnDelete();
            $t->foreign('user_id')->references('id')->on('identity_actors')->restrictOnDelete();
            $t->index(['user_id', 'repository_id']);
        });
        Schema::create('git_credentials', function (Blueprint $t) {
            $t->binary('id', 16, true)->primary();
            $t->binary('user_id', 16, true);
            $t->foreign('user_id')->references('id')->on('identity_actors')->restrictOnDelete();
            $t->binary('token_hash', 32, true)->unique();
            $t->unsignedBigInteger('core_generation');
            $t->string('access', 8);
            $t->dateTime('created_at');
            $t->dateTime('expires_at');
            $t->dateTime('revoked_at')->nullable();
            $t->index(['user_id', 'expires_at']);
        });
    }

    public function down(): void
    {
        if (DB::table('git_credentials')->whereNull('revoked_at')->where('expires_at', '>', now())->exists()
            || DB::table('repositories')->exists()) {
            throw new RuntimeException('Drain Git credentials and reconcile repositories before rollback.');
        }
        Schema::dropIfExists('git_credentials');
        Schema::dropIfExists('repository_grants');
        Schema::dropIfExists('repositories');
    }
};
