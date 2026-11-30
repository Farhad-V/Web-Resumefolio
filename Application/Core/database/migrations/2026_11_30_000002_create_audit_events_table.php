<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_events', function (Blueprint $table) {
            $table->binary('id', 16, true)->primary();
            $table->binary('actor_id', 16, true)->nullable();
            $table->string('event_type', 64)->collation('utf8mb4_bin');
            $table->binary('resource_id', 16, true)->nullable();
            $table->binary('operation_id', 16, true)->nullable();
            $table->string('outcome', 16)->collation('utf8mb4_bin');
            $table->json('metadata_json');
            $table->dateTime('occurred_at', 6);
            $table->index(['occurred_at', 'id']);
            $table->index(['resource_id', 'occurred_at']);
        });
        DB::statement("ALTER TABLE audit_events ADD CONSTRAINT audit_outcome_check CHECK (outcome IN ('accepted','denied','failed','pending','unknown'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
    }
};
