<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('issues', function (Blueprint $t) {
            $t->binary('id', 16, true)->primary();
            $t->binary('repository_id', 16, true);
            $t->foreign('repository_id')->references('id')->on('repositories')->restrictOnDelete();
            $t->unsignedBigInteger('issue_no');
            $t->string('title', 255);
            $t->mediumText('body');
            $t->string('state', 16)->default('todo');
            $t->string('priority', 8)->default('normal');
            $t->binary('assignee_id', 16, true)->nullable();
            $t->foreign('assignee_id')->references('id')->on('identity_actors')->restrictOnDelete();
            $t->date('due_date')->nullable();
            $t->string('due_timezone', 64)->nullable();
            $t->unsignedBigInteger('version')->default(1);
            $t->timestamps();
            $t->unique(['repository_id', 'issue_no']);
            $t->unique(['id', 'repository_id']);
            $t->index(['repository_id', 'state', 'issue_no']);
            $t->index(['assignee_id', 'due_date']);
        });
        DB::statement("ALTER TABLE issues
            ADD CONSTRAINT issues_numbers_valid CHECK (issue_no BETWEEN 1 AND 9007199254740991 AND version BETWEEN 1 AND 9007199254740991),
            ADD CONSTRAINT issues_state_valid CHECK (state IN ('todo','in_progress','done')),
            ADD CONSTRAINT issues_priority_valid CHECK (priority IN ('low','normal','high')),
            ADD CONSTRAINT issues_text_valid CHECK (CHAR_LENGTH(title) BETWEEN 1 AND 255 AND CHAR_LENGTH(body) <= 65535),
            ADD CONSTRAINT issues_due_pair_valid CHECK ((due_date IS NULL AND due_timezone IS NULL) OR (due_date IS NOT NULL AND due_timezone IS NOT NULL))");
    }

    public function down(): void
    {
        if (DB::table('issues')->exists()) {
            throw new RuntimeException('Resolve retained issues before rollback.');
        }
        Schema::dropIfExists('issues');
    }
};
