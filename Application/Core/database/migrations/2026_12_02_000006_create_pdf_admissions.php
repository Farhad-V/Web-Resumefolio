<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pdf_admissions', function (Blueprint $table) {
            $table->binary('artifact_id', 16, true)->primary();
            $table->binary('owner_id', 16, true);
            $table->binary('worker_token_hash', 32, true)->nullable();
            $table->string('state', 16)->collation('ascii_bin');
            $table->timestamps(6);
            $table->foreign(['artifact_id', 'owner_id'])->references(['id', 'owner_id'])->on('artifacts')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement("ALTER TABLE pdf_admissions ADD CONSTRAINT pdf_admission_state CHECK ((state = 'preparing' AND worker_token_hash IS NOT NULL) OR (state IN ('complete','failed') AND worker_token_hash IS NULL))");
    }

    public function down(): void
    {
        if (DB::table('pdf_admissions')->exists()) {
            throw new RuntimeException('PDF admission receipts must be preserved until safely retired.');
        }
        Schema::dropIfExists('pdf_admissions');
    }
};
