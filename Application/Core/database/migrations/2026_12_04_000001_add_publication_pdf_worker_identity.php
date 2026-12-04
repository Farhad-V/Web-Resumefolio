<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('generated_publication_pdfs', function (Blueprint $table) {
            $table->binary('worker_identity', 32, true)->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('generated_publication_pdfs')->whereNotNull('worker_identity')->exists()) {
            throw new RuntimeException('Recorded publication worker ownership must be resolved before rollback.');
        }
        Schema::table('generated_publication_pdfs', fn (Blueprint $table) => $table->dropColumn('worker_identity'));
    }
};
