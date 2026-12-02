<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('artifact_retirements', function (Blueprint $table) {
            $table->binary('artifact_id', 16, true)->primary();
            $table->binary('owner_id', 16, true);
            $table->unsignedBigInteger('requested_version');
            $table->dateTime('completed_at', 6)->nullable();
            $table->timestamps(6);
            $table->foreign(['artifact_id', 'owner_id'])->references(['id', 'owner_id'])->on('artifacts')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE artifact_retirements ADD CONSTRAINT retirement_version CHECK (requested_version BETWEEN 1 AND 9007199254740989)');
    }

    public function down(): void
    {
        if (DB::table('artifact_retirements')->exists()) {
            throw new RuntimeException('Retirement receipts must be preserved until safely retired.');
        }
        Schema::dropIfExists('artifact_retirements');
    }
};
