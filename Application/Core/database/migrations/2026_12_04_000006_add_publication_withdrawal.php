<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publication_revisions', function (Blueprint $t) {
            $t->dateTime('withdrawn_at', 6)->nullable();
            $t->binary('withdraw_operation_id', 16, true)->nullable();
            $t->binary('withdraw_command_sha256', 32, true)->nullable();
            $t->unique(['owner_id', 'withdraw_operation_id'], 'publication_withdrawal_operation');
        });
        DB::statement('ALTER TABLE publication_revisions ADD CONSTRAINT publication_withdrawal_receipt CHECK ((withdrawn_at IS NULL AND withdraw_operation_id IS NULL AND withdraw_command_sha256 IS NULL) OR (withdrawn_at IS NOT NULL AND withdraw_operation_id IS NOT NULL AND withdraw_command_sha256 IS NOT NULL))');
    }

    public function down(): void
    {
        if (DB::table('publication_revisions')->whereNotNull('withdrawn_at')->exists()) {
            throw new RuntimeException('Withdrawal receipts must be retained.');
        }
        DB::statement('ALTER TABLE publication_revisions DROP CHECK publication_withdrawal_receipt');
        Schema::table('publication_revisions', function (Blueprint $t) {
            $t->dropUnique('publication_withdrawal_operation');
            $t->dropColumn(['withdrawn_at', 'withdraw_operation_id', 'withdraw_command_sha256']);
        });
    }
};
