<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Ramsey\Uuid\Uuid;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->unsignedBigInteger('session_generation')->default(1));
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_session_generation_check CHECK (session_generation BETWEEN 1 AND 9007199254740991)');
        Schema::create('profiles', function (Blueprint $table) {
            $table->binary('id', 16, true)->primary();
            $table->binary('owner_id', 16, true)->unique();
            $table->unsignedBigInteger('version')->default(1);
            $table->json('content_json');
            $table->timestamps(6);
            $table->unique(['id', 'owner_id']);
            $table->foreign('owner_id')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE profiles ADD CONSTRAINT profiles_version_check CHECK (version BETWEEN 1 AND 9007199254740991)');
        foreach (DB::table('users')->orderBy('id')->cursor() as $user) {
            DB::table('profiles')->insert(['id' => Uuid::uuid7()->getBytes(), 'owner_id' => $user->id, 'content_json' => '{"entries":[]}', 'created_at' => now()->format('Y-m-d H:i:s.u'), 'updated_at' => now()->format('Y-m-d H:i:s.u')]);
        }
        Schema::create('session_revocations', function (Blueprint $table) {
            $table->binary('session_hash', 32, true)->primary();
            $table->dateTime('expires_at', 6)->index();
        });
        Schema::create('identity_control', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->dateTime('bootstrap_completed_at', 6)->nullable();
        });
        DB::table('identity_control')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('identity_control');
        Schema::dropIfExists('session_revocations');
        Schema::dropIfExists('profiles');
        DB::statement('ALTER TABLE users DROP CHECK users_session_generation_check');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('session_generation'));
    }
};
