<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publication_shares', fn (Blueprint $table) => $table->boolean('youtube_enabled')->default(false));
    }

    public function down(): void
    {
        Schema::table('publication_shares', fn (Blueprint $table) => $table->dropColumn('youtube_enabled'));
    }
};
