<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('git_storage_accounts', fn (Blueprint $t) => $t->string('measurement_kind', 16)->default('logical'));
        Schema::create('git_native_stores', function (Blueprint $t) {
            $t->binary('repository_id', 16, true)->primary();
            $t->foreign('repository_id')->references('id')->on('repositories')->restrictOnDelete();
            $t->binary('filesystem_uuid', 16, true);
            $t->binary('epoch', 16, true);
            $t->unsignedInteger('project_id');
            $t->boolean('enabled')->default(false);
            $t->unique(['filesystem_uuid', 'project_id']);
        });
        Schema::create('git_native_admissions', function (Blueprint $t) {
            $t->binary('operation_id', 16, true)->primary();
            $t->foreign('operation_id')->references('id')->on('git_storage_operations')->restrictOnDelete();
            $t->binary('ticket_digest', 32, true);
            $t->binary('filesystem_uuid', 16, true);
            $t->binary('epoch', 16, true);
            $t->unsignedInteger('project_id');
            $t->dateTime('created_at');
        });
    }

    public function down(): void
    {
        if (DB::table('git_native_admissions')->exists() || DB::table('git_native_stores')->exists()
            || DB::table('git_storage_accounts')->where('measurement_kind', 'allocated')->exists()) {
            throw new RuntimeException('Reconcile native store bindings and allocated-byte history before rollback.');
        }
        Schema::dropIfExists('git_native_admissions');
        Schema::dropIfExists('git_native_stores');
        Schema::table('git_storage_accounts', fn (Blueprint $t) => $t->dropColumn('measurement_kind'));
    }
};
