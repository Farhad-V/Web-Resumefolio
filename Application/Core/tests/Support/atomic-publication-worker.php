<?php

use App\Auth\SessionContext;
use App\Models\User;
use App\Services\PublishesResumes;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || DB::selectOne('SELECT DATABASE() AS name')->name !== 'resumefolio_core_test' || DB::transactionLevel() !== 0) {
    exit(2);
}
$input = json_decode(trim(fgets(STDIN)), true, flags: JSON_THROW_ON_ERROR);
$owner = User::query()->findOrFail(Uuid::fromString($input['user'])->getBytes());
$context = new SessionContext(...$input['context']);
if ($input['mode'] === 'before-commit') {
    DB::listen(function ($query) {
        if (str_starts_with($query->sql, 'insert into `audit_events`') && in_array('resume.publication_created', $query->bindings, true)) {
            // All publication writes have executed, but the owning transaction has not committed.
            echo 'crash-point:'.DB::transactionLevel()."\n";
            fflush(STDOUT);
            fgets(STDIN);
        }
    });
}
echo "ready\n";
fflush(STDOUT);
fgets(STDIN);
app(PublishesResumes::class)->publish($owner, $context, $input['resume'], 'en', $input['command']);
// Committed, with no result delivered to the caller.
echo 'crash-point:'.DB::transactionLevel()."\n";
fflush(STDOUT);
fgets(STDIN);
