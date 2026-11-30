<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('storage_reservations', function (Blueprint $table) {
            $table->binary('payload_identity', 32, true)->nullable();
            $table->boolean('cleanup_requested')->default(false);
            $table->boolean('legacy_protected')->default(false);
            $table->unique(['id', 'owner_id']);
        });
        DB::table('storage_reservations')->where('state', 'protected')->update(['legacy_protected' => true]);
        Schema::create('storage_references', function (Blueprint $table) {
            $table->binary('reservation_id', 16, true);
            $table->binary('owner_id', 16, true);
            $table->string('consumer_type', 16);
            $table->binary('consumer_id', 16, true);
            $table->dateTime('created_at', 6);
            $table->primary(['reservation_id', 'consumer_type', 'consumer_id']);
            $table->foreign(['reservation_id', 'owner_id'])->references(['id', 'owner_id'])->on('storage_reservations')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement("ALTER TABLE storage_references ADD CONSTRAINT storage_reference_kind CHECK (consumer_type IN ('draft','publication','submission','rendition'))");
    }

    public function down(): void
    {
        if (DB::table('storage_references')->exists() || DB::table('storage_reservations')->where('cleanup_requested', true)->where('state', '!=', 'released')->exists()) {
            throw new RuntimeException('Resolve storage references and cleanup intent before rollback.');
        }
        Schema::dropIfExists('storage_references');
        Schema::table('storage_reservations', function (Blueprint $table) {
            $table->dropUnique(['id', 'owner_id']);
            $table->dropColumn(['payload_identity', 'cleanup_requested', 'legacy_protected']);
        });
    }
};
