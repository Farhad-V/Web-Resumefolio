<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dateTime('follow_up_completed_at', 6)->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('applications')->whereNotNull('follow_up_completed_at')->exists()) {
            throw new RuntimeException('Follow-up completion records must be preserved.');
        }
        Schema::table('applications', function (Blueprint $table) {
            $table->dropColumn('follow_up_completed_at');
        });
    }
};
