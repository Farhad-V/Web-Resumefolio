<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('artifacts', function (Blueprint $table) {
            $table->binary('id', 16, true)->primary();
            $table->binary('owner_id', 16, true);
            $table->binary('reservation_id', 16, true)->unique();
            $table->unsignedBigInteger('reservation_version');
            $table->string('name', 120);
            $table->string('storage_key', 255)->collation('ascii_bin')->unique();
            $table->binary('sha256', 32, true);
            $table->unsignedBigInteger('size_bytes');
            $table->string('detected_mime', 127)->collation('ascii_bin');
            $table->string('locale', 2)->collation('ascii_bin')->nullable();
            $table->string('state', 16)->collation('ascii_bin');
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamps(6);
            $table->unique(['id', 'owner_id']);
            $table->index(['owner_id', 'state']);
            $table->foreign('owner_id')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['reservation_id', 'owner_id'])->references(['id', 'owner_id'])->on('storage_reservations')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement("ALTER TABLE artifacts ADD CONSTRAINT artifacts_state_check CHECK (state IN ('quarantined','processing','usable','failed','retired','deleting','deleted'))");
        DB::statement("ALTER TABLE artifacts ADD CONSTRAINT artifacts_locale_check CHECK (locale IS NULL OR locale IN ('en','de'))");
        DB::statement('ALTER TABLE artifacts ADD CONSTRAINT artifacts_bounds CHECK (size_bytes BETWEEN 1 AND 262144000 AND version BETWEEN 1 AND 9007199254740991 AND reservation_version BETWEEN 1 AND 9007199254740991)');
        DB::statement('ALTER TABLE storage_references DROP CHECK storage_reference_kind');
        DB::statement("ALTER TABLE storage_references ADD CONSTRAINT storage_reference_kind CHECK (consumer_type IN ('draft','publication','submission','rendition','artifact'))");
    }

    public function down(): void
    {
        if (DB::table('artifacts')->exists() || DB::table('storage_references')->where('consumer_type', 'artifact')->exists()) {
            throw new RuntimeException('Private artifacts must be safely retired before rollback.');
        }
        Schema::dropIfExists('artifacts');
        DB::statement('ALTER TABLE storage_references DROP CHECK storage_reference_kind');
        DB::statement("ALTER TABLE storage_references ADD CONSTRAINT storage_reference_kind CHECK (consumer_type IN ('draft','publication','submission','rendition'))");
    }
};
