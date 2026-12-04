<?php

use App\Auth\SessionContext;
use App\Models\User;
use App\Services\GeneratedPublicationPdfs;
use App\Services\PublicationPdfRenderer;
use App\Services\StorageCapacity;
use App\Services\StorageReservations;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || DB::selectOne('SELECT DATABASE() AS name')->name !== 'resumefolio_core_test') {
    exit(2);
}
$input = json_decode(trim(fgets(STDIN)), true, flags: JSON_THROW_ON_ERROR);
$owner = User::query()->findOrFail(Uuid::fromString($input['user'])->getBytes());
$context = new SessionContext(...$input['context']);
app()->instance(StorageCapacity::class, new class extends StorageCapacity
{
    public function snapshot(): array
    {
        return ['free' => 80 * 1024 ** 3, 'total' => 100 * 1024 ** 3];
    }
});
if ($input['mode'] === 'before-render') {
    app()->instance(PublicationPdfRenderer::class, new class extends PublicationPdfRenderer
    {
        public function render(array $inputs): string
        {
            echo "crash-point\n";
            fflush(STDOUT);
            fgets(STDIN);

            return parent::render($inputs);
        }
    });
} elseif ($input['mode'] === 'after-admission') {
    app()->instance(StorageReservations::class, new class(app(StorageCapacity::class)) extends StorageReservations
    {
        public function finishPublicationPdf(User $actor, ?SessionContext $context, array $receipt, ?string $artifactId): array
        {
            if ($artifactId !== null) {
                echo "crash-point\n";
                fflush(STDOUT);
                fgets(STDIN);
            }

            return parent::finishPublicationPdf($actor, $context, $receipt, $artifactId);
        }
    });
}
echo "ready\n";
fflush(STDOUT);
fgets(STDIN);
$result = app(GeneratedPublicationPdfs::class)->generate($owner, $context, $input['resume'], $input['publication'], $input['operation']);
echo "crash-point\n";
fflush(STDOUT);
fgets(STDIN);
echo json_encode($result, JSON_THROW_ON_ERROR)."\n";
