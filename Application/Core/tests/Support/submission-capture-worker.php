<?php

use App\Auth\SessionContext;
use App\Models\User;
use App\Services\StorageReservations;
use App\Services\SubmittedMaterialVerifier;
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
if ($input['mode'] === 'pending') {
    app()->instance(SubmittedMaterialVerifier::class, new class extends SubmittedMaterialVerifier
    {
        public function verify(string $owner, array $files): void
        {
            parent::verify($owner, $files);
            echo 'holding:'.DB::transactionLevel()."\n";
            fflush(STDOUT);
            fgets(STDIN);
        }
    });
} elseif ($input['mode'] === 'before-commit') {
    DB::listen(function ($query) {
        if (str_starts_with($query->sql, 'insert into `audit_events`') && in_array('submission.captured', $query->bindings, true)) {
            echo 'holding:'.DB::transactionLevel()."\n";
            fflush(STDOUT);
            fgets(STDIN);
        }
    });
}
$result = app(StorageReservations::class)->captureSubmission($owner, $context, $input['resume'], $input['application'], $input['command']);
echo 'committed:'.json_encode($result, JSON_THROW_ON_ERROR)."\n";
fflush(STDOUT);
fgets(STDIN);
