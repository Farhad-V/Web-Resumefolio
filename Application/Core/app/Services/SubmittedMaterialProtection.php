<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class SubmittedMaterialProtection
{
    public function held(string $column, string $id): bool
    {
        return DB::table('submission_artifacts')->where($column, $id)->exists()
            || DB::table('submission_capture_artifacts as files')->join('submission_captures as captures', 'captures.id', '=', 'files.capture_id')
                ->where('files.'.$column, $id)->whereNull('captures.reconciled_at')->exists();
    }
}
