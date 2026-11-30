<?php

use App\Auth\SessionContext;
use App\Models\User;
use App\Services\AccountAdministration;
use App\Services\BootstrapAdministrator;
use Illuminate\Auth\Access\AuthorizationException;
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
$input = json_decode(fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
$actor = isset($input['actorId']) ? User::query()->findOrFail(Uuid::fromString($input['actorId'])->getBytes()) : null;
echo "ready\n";
flush();
if (trim(fgets(STDIN)) !== 'go') {
    exit(3);
}
try {
    if ($input['mode'] === 'bootstrap') {
        $app->make(BootstrapAdministrator::class)->create($input['email'], 'A synthetic operator race passphrase', 'SYNTHETIC-RACE-REVIEW');
    } else {
        $context = new SessionContext(...$input['context']);
        $app->make(AccountAdministration::class)->change($actor, $input['targetId'], 'administrator', $input['value'], 1, $context);
    }
    echo "accepted\n";
} catch (AuthorizationException) {
    echo "forbidden\n";
} catch (HttpException $exception) {
    echo $exception->getStatusCode() === 409 ? "conflict\n" : "forbidden\n";
} catch (RuntimeException) {
    echo "bootstrap_unavailable\n";
}
