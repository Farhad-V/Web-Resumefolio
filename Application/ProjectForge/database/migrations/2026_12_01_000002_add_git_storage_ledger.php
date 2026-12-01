<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('git_storage_global', function (Blueprint $t) {
            $t->unsignedTinyInteger('id')->primary();
            $t->unsignedBigInteger('used_bytes')->default(0);
            $t->unsignedBigInteger('reserved_bytes')->default(0);
            $t->boolean('blocked')->default(false);
        });
        DB::table('git_storage_global')->insert(['id' => 1]);
        Schema::create('git_storage_accounts', function (Blueprint $t) {
            $t->binary('repository_id', 16, true)->primary();
            $t->foreign('repository_id')->references('id')->on('repositories')->restrictOnDelete();
            $t->unsignedBigInteger('used_bytes');
            $t->unsignedBigInteger('reserved_bytes')->default(0);
        });
        Schema::create('git_storage_operations', function (Blueprint $t) {
            $t->binary('id', 16, true)->primary();
            $t->binary('repository_id', 16, true);
            $t->foreign('repository_id')->references('repository_id')->on('git_storage_accounts')->restrictOnDelete();
            $t->unsignedBigInteger('before_bytes');
            $t->unsignedBigInteger('reserved_bytes');
            $t->unsignedBigInteger('after_bytes')->nullable();
            $t->string('state', 16);
            $t->unsignedBigInteger('version')->default(1);
            $t->dateTime('created_at');
            $t->dateTime('updated_at');
            $t->index(['repository_id', 'state']);
        });
    }

    public function down(): void
    {
        if (DB::table('git_storage_accounts')->exists() || DB::table('git_storage_operations')->exists()) {
            throw new RuntimeException('Reconcile Git bytes and operation history before ledger rollback.');
        }
        Schema::dropIfExists('git_storage_operations');
        Schema::dropIfExists('git_storage_accounts');
        Schema::dropIfExists('git_storage_global');
    }
};
