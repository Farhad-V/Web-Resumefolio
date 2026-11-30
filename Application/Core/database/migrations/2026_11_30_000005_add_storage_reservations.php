<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storage_policies', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('global_bytes');
            $table->unsignedBigInteger('user_bytes');
            $table->json('file_bytes_json');
            $table->unsignedBigInteger('version')->default(1);
        });
        DB::table('storage_policies')->insert(['id' => 1, 'global_bytes' => 5368709120, 'user_bytes' => 1073741824,
            'file_bytes_json' => json_encode(['video' => 262144000, 'audio' => 52428800, 'pdf' => 15728640, 'image' => 10485760, 'text' => 2097152], JSON_THROW_ON_ERROR)]);
        DB::statement('ALTER TABLE storage_policies ADD CONSTRAINT storage_policy_bounds CHECK (id = 1 AND global_bytes BETWEEN 1 AND 5368709120 AND user_bytes BETWEEN 1 AND 1073741824 AND version BETWEEN 1 AND 9007199254740991)');
        Schema::create('storage_accounts', function (Blueprint $table) {
            $table->string('scope', 16);
            $table->string('subject_key', 64);
            $table->unsignedBigInteger('used_bytes')->default(0);
            $table->unsignedBigInteger('reserved_bytes')->default(0);
            $table->unsignedBigInteger('version')->default(1);
            $table->primary(['scope', 'subject_key']);
        });
        DB::statement("ALTER TABLE storage_accounts ADD CONSTRAINT storage_account_bounds CHECK (scope IN ('global','user') AND used_bytes + reserved_bytes <= 9007199254740991 AND version BETWEEN 1 AND 9007199254740991)");
        DB::table('storage_accounts')->insert(['scope' => 'global', 'subject_key' => 'core']);
        Schema::create('storage_reservations', function (Blueprint $table) {
            $table->binary('id', 16, true)->primary();
            $table->binary('owner_id', 16, true);
            $table->binary('operation_id', 16, true);
            $table->string('category', 16);
            $table->unsignedBigInteger('bytes');
            $table->unsignedBigInteger('materialized_bytes')->default(0);
            $table->string('state', 16);
            $table->unsignedBigInteger('version')->default(1);
            $table->unsignedBigInteger('policy_version');
            $table->dateTime('expires_at', 6);
            $table->timestamps(6);
            $table->unique(['owner_id', 'operation_id']);
            $table->index(['owner_id', 'state']);
            $table->index(['state', 'expires_at']);
            $table->foreign('owner_id')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement("ALTER TABLE storage_reservations ADD CONSTRAINT storage_reservation_bounds CHECK (bytes BETWEEN 1 AND 262144000 AND materialized_bytes <= bytes AND version BETWEEN 1 AND 9007199254740991 AND policy_version BETWEEN 1 AND 9007199254740991 AND category IN ('video','audio','pdf','image','text') AND state IN ('reserved','protected','finalized','released','uncertain'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('storage_reservations');
        Schema::dropIfExists('storage_accounts');
        Schema::dropIfExists('storage_policies');
    }
};
