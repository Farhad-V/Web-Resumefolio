<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->binary('id', 16, true)->primary();
            $table->string('email_normalized', 254)->collation('utf8mb4_bin')->unique();
            $table->string('password_hash')->nullable();
            $table->string('state', 16)->collation('utf8mb4_bin')->default('invited');
            $table->boolean('is_admin')->default(false);
            $table->boolean('projectforge_entitlement')->default(false);
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamps(6);
        });
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_state_check CHECK (state IN ('invited','active','suspended','disabled')), ADD CONSTRAINT users_version_check CHECK (version BETWEEN 1 AND 9007199254740991), ADD CONSTRAINT users_password_check CHECK (state <> 'active' OR password_hash IS NOT NULL)");
        Schema::create('invitations', function (Blueprint $table) {
            $table->binary('id', 16, true)->primary();
            $table->binary('user_id', 16, true);
            $table->binary('token_hash', 32, true)->unique();
            $table->dateTime('expires_at', 6);
            $table->dateTime('consumed_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->index(['user_id', 'expires_at']);
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitations');
        Schema::dropIfExists('users');
    }
};
