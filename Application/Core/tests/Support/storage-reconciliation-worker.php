<?php

use App\Auth\SessionContext;
use App\Models\User;
use App\Services\StorageCapacity;
use App\Services\StorageReservations;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || DB::selectOne('SELECT DATABASE() AS name')->name !== 'resumefolio_core_test') {
    exit(2);
}
$input = json_decode(trim(fgets(STDIN)), true, flags: JSON_THROW_ON_ERROR);
$user = User::query()->findOrFail(Uuid::fromString($input['user'])->getBytes());
$context = new SessionContext(...$input['context']);
$service = app(StorageReservations::class);
$capacity = app(StorageCapacity::class);
echo "ready\n";
fflush(STDOUT);
fgets(STDIN);
try {
    if ($input['action'] === 'receive') {
        $slot = $capacity->acquireReceiver();
        $receipt = $service->beginReceive($user, $context, $input['id'], 100);
        $file = $capacity->createTemporary($receipt['reservation']->temporaryKey());
        $service->claimReceivedPayload($user, $context, $input['id'], $receipt['token'], $file);
        $service->writeReceivedChunk($user, $context, $input['id'], $receipt['token'], $file, 'partial');
        echo "crash-point\n";
        fflush(STDOUT);
        fgets(STDIN); // Parent kills this worker, without PHP finally/cleanup.
        exit(4);
    }
    if ($input['action'] === 'unlink') {
        DB::listen(function ($query) {
            if (str_starts_with($query->sql, 'insert into `audit_events`') && in_array('storage.released', $query->bindings, true)) {
                echo "crash-point\n";
                fflush(STDOUT);
                fgets(STDIN); // Unlink happened, final SQL transaction is uncommitted.
                exit(4);
            }
        });
        $service->release($user, $context, $input['id']);
    } elseif ($input['action'] === 'reference') {
        $service->addReference($user, $context, $input['id'], 'draft', $input['consumer']);
        echo "protected\n";
    } else {
        echo $service->reconcile($user, $context, $input['id'], $input['version'], true)['outcome']."\n";
    }
} catch (HttpException $exception) {
    echo 'denied:'.$exception->getStatusCode()."\n";
}
