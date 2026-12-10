<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('git_read_cursor_mutex', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
        });
        DB::table('git_read_cursor_mutex')->insert(['id' => 1]);
        Schema::create('git_read_cursors', function (Blueprint $table) {
            $table->binary('id', 16, true)->primary();
            $table->binary('actor_id', 16, true)->index();
            $table->binary('context_digest', 32, true);
            $table->mediumText('payload');
            $table->unsignedInteger('payload_bytes');
            $table->dateTime('created_at');
            $table->dateTime('expires_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('git_read_cursors');
        Schema::dropIfExists('git_read_cursor_mutex');
    }
};
