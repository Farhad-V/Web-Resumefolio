<?php

use App\Auth\SessionContext;
use App\Models\StorageReservation;
use App\Models\User;
use App\Services\GeneratedPublicationPdfs;
use App\Services\StorageCapacity;
use App\Services\StorageContentReceiver;
use App\Services\StorageReservations;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || DB::selectOne('SELECT DATABASE() AS name')->name !== 'resumefolio_core_test' || DB::transactionLevel() !== 0) {
    exit(2);
}
$input = json_decode(trim(fgets(STDIN)), true, flags: JSON_THROW_ON_ERROR);
$owner = User::query()->findOrFail(Uuid::fromString($input['user'])->getBytes());
$context = new SessionContext(...$input['context']);
function reconciliationPause(): void
{
    echo 'holding:'.DB::transactionLevel()."\n";
    fflush(STDOUT);
    fgets(STDIN);
}
app()->instance(StorageCapacity::class, new class($input['mode']) extends StorageCapacity
{
    public function __construct(private string $mode) {}

    public function snapshot(): array
    {
        return ['free' => 80 * 1024 ** 3, 'total' => 100 * 1024 ** 3];
    }

    public function removeTemporary(string $key): bool
    {
        if ($this->mode === 'before-unlink') {
            reconciliationPause();
        }
        $removed = parent::removeTemporary($key);
        if ($removed && $this->mode === 'after-unlink') {
            reconciliationPause();
        }

        return $removed;
    }
});
if ($input['mode'] === 'before-receive') {
    app()->instance(StorageContentReceiver::class, new class(app(StorageReservations::class), app(StorageCapacity::class)) extends StorageContentReceiver
    {
        public function receive(User $actor, SessionContext $context, string $id, $source, ?int $declared, ?Closure $complete = null): StorageReservation
        {
            reconciliationPause();

            return parent::receive($actor, $context, $id, $source, $declared, $complete);
        }
    });
} elseif (in_array($input['mode'], ['in-receive', 'after-admission'], true)) {
    app()->instance(StorageReservations::class, new class(app(StorageCapacity::class), $input['mode']) extends StorageReservations
    {
        public function __construct(StorageCapacity $capacity, private string $mode)
        {
            parent::__construct($capacity);
        }

        public function beginReceive(User $actor, SessionContext $context, string $id, ?int $declared): array
        {
            $receipt = parent::beginReceive($actor, $context, $id, $declared);
            if ($this->mode === 'in-receive') {
                reconciliationPause();
            }

            return $receipt;
        }

        public function finishPublicationPdf(User $actor, ?SessionContext $context, array $receipt, ?string $artifactId): array
        {
            if ($this->mode === 'after-admission' && $artifactId !== null) {
                reconciliationPause();
            }

            return parent::finishPublicationPdf($actor, $context, $receipt, $artifactId);
        }
    });
}
echo "ready\n";
fflush(STDOUT);
fgets(STDIN);
try {
    if (in_array($input['mode'], ['before-receive', 'in-receive', 'after-admission'], true)) {
        $result = app(GeneratedPublicationPdfs::class)->generate($owner, $context, $input['resume'], $input['publication'], $input['operation']);
    } else {
        $result = app(StorageReservations::class)->reconcilePublicationPdf($owner, $context, $input['resume'], $input['publication'], $input['rendition'], $input['command']);
    }
    echo 'result:'.json_encode(['status' => 200, 'result' => $result], JSON_THROW_ON_ERROR)."\n";
    fflush(STDOUT);
    if ($input['mode'] === 'after-commit') {
        reconciliationPause();
    }
} catch (HttpException $error) {
    echo 'result:'.json_encode(['status' => $error->getStatusCode()], JSON_THROW_ON_ERROR)."\n";
}
