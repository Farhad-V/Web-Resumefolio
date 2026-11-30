<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('storage_reservations', fn (Blueprint $table) => $table->binary('receive_token_hash', 32, true)->nullable());
        DB::statement('ALTER TABLE storage_reservations DROP CHECK storage_reservation_bounds');
        DB::statement("ALTER TABLE storage_reservations ADD CONSTRAINT storage_reservation_bounds CHECK (bytes BETWEEN 1 AND 262144000 AND materialized_bytes <= bytes AND version BETWEEN 1 AND 9007199254740991 AND policy_version BETWEEN 1 AND 9007199254740991 AND category IN ('video','audio','pdf','image','text') AND state IN ('reserved','receiving','protected','finalized','released','uncertain'))");
        DB::statement("ALTER TABLE storage_reservations ADD CONSTRAINT storage_receiving_owner CHECK ((state = 'receiving' AND receive_token_hash IS NOT NULL) OR (state <> 'receiving' AND receive_token_hash IS NULL))");
    }

    public function down(): void
    {
        // A receiving write may still own its payload. Refuse rollback until reconciled.
        if (DB::table('storage_reservations')->where('state', 'receiving')->exists()) {
            throw new RuntimeException('Reconcile receiving reservations before rollback.');
        }
        DB::statement('ALTER TABLE storage_reservations DROP CHECK storage_receiving_owner');
        Schema::table('storage_reservations', fn (Blueprint $table) => $table->dropColumn('receive_token_hash'));
        DB::statement('ALTER TABLE storage_reservations DROP CHECK storage_reservation_bounds');
        DB::statement("ALTER TABLE storage_reservations ADD CONSTRAINT storage_reservation_bounds CHECK (bytes BETWEEN 1 AND 262144000 AND materialized_bytes <= bytes AND version BETWEEN 1 AND 9007199254740991 AND policy_version BETWEEN 1 AND 9007199254740991 AND category IN ('video','audio','pdf','image','text') AND state IN ('reserved','protected','finalized','released','uncertain'))");
    }
};
