<?php

use App\Auth\SessionContext;
use App\Models\User;
use App\Services\ResumeDrafts;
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
$owner = User::query()->findOrFail(Uuid::fromString($input['user'])->getBytes());
$context = new SessionContext(...$input['context']);
$service = app(StorageReservations::class);
echo "ready\n";
fflush(STDOUT);
fgets(STDIN);
try {
    if ($input['action'] === 'stage') {
        $slot = app(StorageCapacity::class)->acquireImageProcessor();
        $service->beginImage($owner, $context, $input['source'], $input['sourceVersion'], 'interrupted.png', null);
        echo "crash-point\n";
        fflush(STDOUT);
        fgets(STDIN);
        exit(4);
    }
    if ($input['action'] === 'unlink') {
        DB::listen(function ($query) {
            if (str_starts_with($query->sql, 'insert into `audit_events`') && in_array('storage.released', $query->bindings, true)) {
                echo "crash-point\n";
                fflush(STDOUT);
                fgets(STDIN);
                exit(4);
            }
        });
    }
    if ($input['action'] === 'select') {
        app(ResumeDrafts::class)->save($owner, $input['resume'], 'en', 1, [], $context, [$input['artifact']]);
        echo "selected\n";
    } else {
        echo $service->retireArtifact($owner, $context, $input['artifact'], 1, true)['outcome']."\n";
    }
} catch (HttpException $exception) {
    echo 'denied:'.$exception->getStatusCode()."\n";
}
