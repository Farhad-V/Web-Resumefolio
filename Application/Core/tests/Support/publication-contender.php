<?php

use App\Auth\SessionContext;
use App\Models\Artifact;
use App\Models\User;
use App\Services\ArtifactContent;
use App\Services\PublishesResumes;
use App\Services\StorageCapacity;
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
app()->instance(ArtifactContent::class, new class(app(StorageCapacity::class), (bool) ($input['verificationHold'] ?? false)) extends ArtifactContent
{
    public function __construct(StorageCapacity $capacity, private bool $pause)
    {
        parent::__construct($capacity);
    }

    public function verified(Artifact $artifact)
    {
        echo 'file-verification:'.DB::transactionLevel()."\n";
        fflush(STDOUT);
        $file = parent::verified($artifact);
        echo 'verified:'.DB::transactionLevel()."\n";
        fflush(STDOUT);
        if ($this->pause) {
            fgets(STDIN);
        }

        return $file;
    }
});
if ($input['hold']) {
    DB::listen(function ($query) {
        if (str_starts_with($query->sql, 'insert into `audit_events`') && in_array('resume.publication_created', $query->bindings, true)) {
            echo 'holding:'.DB::transactionLevel()."\n";
            fflush(STDOUT);
            fgets(STDIN);
        }
    });
}
echo 'ready:'.DB::selectOne('SELECT CONNECTION_ID() AS id')->id."\n";
fflush(STDOUT);
fgets(STDIN);
echo "attempting\n";
fflush(STDOUT);
try {
    $result = app(PublishesResumes::class)->publish($owner, $context, $input['resume'], 'en', $input['command']);
    $result['status'] = $result['created'] ? 201 : 200;
} catch (HttpException $exception) {
    $result = ['status' => $exception->getStatusCode()];
}
echo 'result:'.json_encode($result, JSON_THROW_ON_ERROR)."\n";
