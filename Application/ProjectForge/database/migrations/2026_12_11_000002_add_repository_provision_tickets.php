<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('git_storage_operations', fn (Blueprint $t) => $t->string('purpose', 16)->default('receive'));
        Schema::create('repository_provision_tickets', function (Blueprint $t) {
            $t->binary('repository_id', 16, true)->primary();
            $t->foreign('repository_id')->references('repository_id')->on('repository_provision_requests')->restrictOnDelete();
            $t->binary('operation_id', 16, true)->unique();
            $t->foreign('operation_id')->references('id')->on('git_storage_operations')->restrictOnDelete();
            $t->binary('ticket_digest', 32, true);
            $t->text('envelope');
            $t->boolean('initialized')->default(false);
            $t->unsignedBigInteger('allocated_bytes')->nullable();
            $t->dateTime('created_at');
        });
    }

    public function down(): void
    {
        if (DB::table('repository_provision_tickets')->exists()
            || DB::table('git_storage_operations')->where('purpose', 'provision')->exists()) {
            throw new RuntimeException('Reconcile provisioning tickets and accounting before rollback.');
        }
        Schema::dropIfExists('repository_provision_tickets');
        Schema::table('git_storage_operations', fn (Blueprint $t) => $t->dropColumn('purpose'));
    }
};
