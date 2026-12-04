<?php

use App\Models\User;
use App\Services\StorageReservations;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Ramsey\Uuid\Uuid;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('submissions:dispatch-outbox {--limit=100}', function () {
    $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
    if ($limit === false) {
        $this->error('Choose a limit between 1 and 1000.');

        return 2;
    }
    $rows = DB::table('submission_outbox')->whereNull('completed_at')->orderBy('created_at')->limit($limit)->get();
    foreach ($rows as $row) {
        $owner = User::query()->findOrFail($row->owner_id);
        app(StorageReservations::class)->dispatchSubmissionOutbox($owner, (string) Uuid::fromBytes($row->capture_id));
    }
})->purpose('Retry durable submitted-material reference delivery');

Schedule::command('submissions:dispatch-outbox')->everyMinute()->withoutOverlapping();
