<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['applications', 'resume_drafts'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dateTime('trash_reclaimed_at', 6)->nullable();
                $table->index(['owner_id', 'trash_reclaimed_at', 'deleted_at']);
            });
            DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_trash_reclaimed CHECK (trash_reclaimed_at IS NULL OR deleted_at IS NOT NULL)");
        }
    }

    public function down(): void
    {
        foreach (['applications', 'resume_drafts'] as $name) {
            if (DB::table($name)->whereNotNull('trash_reclaimed_at')->exists()) {
                throw new RuntimeException('Reclaimed trash content cannot be restored by a schema rollback.');
            }
        }
        foreach (['applications', 'resume_drafts'] as $name) {
            DB::statement("ALTER TABLE {$name} DROP CHECK {$name}_trash_reclaimed");
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['owner_id', 'trash_reclaimed_at', 'deleted_at']);
                $table->dropColumn('trash_reclaimed_at');
            });
        }
    }
};
