<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('artifacts', function (Blueprint $table) {
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
        });
        DB::statement('ALTER TABLE artifacts ADD CONSTRAINT artifact_dimensions CHECK ((width IS NULL AND height IS NULL) OR (width IS NOT NULL AND height IS NOT NULL AND width > 0 AND height > 0 AND width <= 12000000 DIV height))');
        Schema::create('image_admissions', function (Blueprint $table) {
            $table->binary('id', 16, true)->primary();
            $table->binary('owner_id', 16, true);
            $table->binary('artifact_id', 16, true)->unique();
            $table->binary('source_reservation_id', 16, true)->unique();
            $table->binary('output_reservation_id', 16, true)->unique();
            $table->unsignedBigInteger('source_version');
            $table->binary('source_sha256', 32, true);
            $table->binary('worker_token_hash', 32, true)->nullable();
            $table->string('state', 16)->collation('ascii_bin');
            $table->timestamps(6);
            $table->index(['owner_id', 'state']);
            $table->foreign(['artifact_id', 'owner_id'])->references(['id', 'owner_id'])->on('artifacts')->restrictOnDelete()->restrictOnUpdate();
            foreach (['source_reservation_id', 'output_reservation_id'] as $column) {
                $table->foreign([$column, 'owner_id'])->references(['id', 'owner_id'])->on('storage_reservations')->restrictOnDelete()->restrictOnUpdate();
            }
        });
        DB::statement("ALTER TABLE image_admissions ADD CONSTRAINT image_admission_state CHECK ((state = 'preparing' AND worker_token_hash IS NOT NULL) OR (state IN ('complete','failed') AND worker_token_hash IS NULL))");
        DB::statement('ALTER TABLE image_admissions ADD CONSTRAINT image_admission_version CHECK (source_version BETWEEN 1 AND 9007199254740991)');
    }

    public function down(): void
    {
        if (DB::table('image_admissions')->exists()) {
            throw new RuntimeException('Image admissions must be safely retired before rollback.');
        }
        Schema::dropIfExists('image_admissions');
        DB::statement('ALTER TABLE artifacts DROP CHECK artifact_dimensions');
        Schema::table('artifacts', fn (Blueprint $table) => $table->dropColumn(['width', 'height']));
    }
};
