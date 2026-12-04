<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['applications' => ['archived_at', 'deleted_at'], 'submission_captures' => ['reconciled_at'], 'submission_outbox' => ['completed_at']] as $name => $nullable) {
            Schema::table($name, function (Blueprint $t) use ($nullable, $name) {
                foreach ($nullable as $column) {
                    $t->dateTime($column, 6)->nullable()->change();
                }
                $t->dateTime('created_at', 6)->change();
                if ($name !== 'submission_outbox') {
                    $t->dateTime('updated_at', 6)->change();
                }
            });
        }
        Schema::table('submission_events', function (Blueprint $t) {
            $t->dateTime('submitted_at', 6)->change();
            $t->dateTime('created_at', 6)->change();
            $t->string('submitted_timezone', 64)->collation('ascii_bin')->change();
        });
        DB::statement('ALTER TABLE submission_events ADD CONSTRAINT submission_event_number CHECK (event_no BETWEEN 1 AND 9007199254740991)');
        foreach (['submission_artifacts', 'submission_capture_artifacts'] as $name) {
            Schema::table($name, fn (Blueprint $t) => $t->string('purpose', 32)->collation('ascii_bin')->change());
            DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_purpose CHECK (purpose IN ('resume_pdf','cover_letter','supporting_material') AND position BETWEEN 0 AND 19)");
        }
    }

    public function down(): void
    {
        if (DB::table('applications')->exists()) {
            throw new RuntimeException('Retained actual-material history must be resolved before rollback.');
        }
        DB::statement('ALTER TABLE submission_events DROP CHECK submission_event_number');
        foreach (['submission_artifacts', 'submission_capture_artifacts'] as $name) {
            DB::statement("ALTER TABLE {$name} DROP CHECK {$name}_purpose");
        }
    }
};
