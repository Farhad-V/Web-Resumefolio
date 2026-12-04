<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publication_shares', function (Blueprint $table) {
            $table->binary('id', 16, true)->primary();
            $table->binary('owner_id', 16, true);
            $table->binary('resume_id', 16, true);
            $table->binary('publication_id', 16, true);
            $table->binary('operation_id', 16, true);
            $table->binary('command_hash', 32, true);
            $table->binary('token_hash', 32, true)->unique();
            $table->text('token_encrypted');
            $table->string('password_hash', 255);
            $table->unsignedBigInteger('generation')->default(1);
            $table->string('state', 16)->default('active');
            $table->timestamps();
            $table->unique(['owner_id', 'operation_id']);
            $table->index(['publication_id', 'state']);
            $table->foreign('owner_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('resume_id')->references('id')->on('resumes')->restrictOnDelete();
            $table->foreign('publication_id')->references('id')->on('publication_revisions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('publication_shares')->exists()) {
            throw new RuntimeException('Publication shares must be explicitly resolved before rollback.');
        }
        Schema::dropIfExists('publication_shares');
    }
};
