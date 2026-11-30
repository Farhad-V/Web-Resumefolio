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
app()->instance(StorageCapacity::class, new class extends StorageCapacity
{
    public function snapshot(): array
    {
        return ['free' => 80 * 1024 ** 3, 'total' => 100 * 1024 ** 3];
    }
});
$input = json_decode(trim(fgets(STDIN)), true, flags: JSON_THROW_ON_ERROR);
$user = User::query()->findOrFail(Uuid::fromString($input['userId'])->getBytes());
$context = new SessionContext(...$input['context']);
echo "ready\n";
fflush(STDOUT);
fgets(STDIN);
try {
    $row = app(StorageReservations::class)->reserve($user, $context, $input['operation'], 'text', 60);
    echo 'accepted:'.Uuid::fromBytes($row->id)."\n";
} catch (HttpException $exception) {
    if ($exception->getStatusCode() !== 409) {
        exit(3);
    }
    echo "conflict\n";
}
