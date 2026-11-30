<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identity_oauth_clients', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('name');
            $t->string('secret')->nullable();
            $t->string('provider')->nullable();
            $t->text('redirect_uris');
            $t->text('grant_types');
            $t->boolean('revoked')->default(false);
            $t->timestamps();
        });
        Schema::create('identity_oauth_codes', function (Blueprint $t) {
            $t->char('id', 80)->primary();
            $t->uuid('user_id')->index();
            $t->foreignUuid('client_id')->constrained('identity_oauth_clients')->restrictOnDelete();
            $t->text('scopes');
            $t->boolean('revoked');
            $t->dateTime('expires_at');
            $t->unsignedBigInteger('generation');
            $t->char('session_hash', 64)->collation('ascii_bin');
        });
        Schema::create('identity_oauth_tokens', function (Blueprint $t) {
            $t->char('id', 80)->primary();
            $t->uuid('user_id')->index();
            $t->foreignUuid('client_id')->constrained('identity_oauth_clients')->restrictOnDelete();
            $t->text('scopes');
            $t->boolean('revoked');
            $t->dateTime('expires_at');
            $t->unsignedBigInteger('generation');
            $t->char('session_hash', 64)->collation('ascii_bin');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('identity_oauth_tokens')->where('revoked', false)->where('expires_at', '>', now())->exists()
            || DB::table('identity_oauth_codes')->where('revoked', false)->where('expires_at', '>', now())->exists()) {
            throw new RuntimeException('Drain identity credentials before rollback.');
        }
        Schema::dropIfExists('identity_oauth_tokens');
        Schema::dropIfExists('identity_oauth_codes');
        Schema::dropIfExists('identity_oauth_clients');
    }
};
