<?php

use App\Models\User;
use App\Services\PasswordRecovery;
use App\Services\SecondFactorChallenge;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || config('database.connections.mysql.database') !== 'resumefolio_core_test') {
    exit(2);
}
$input = json_decode(fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
$request = Request::create('/two-factor-challenge', 'POST');
if ($input['mode'] === 'factor') {
    $user = User::query()->findOrFail(Uuid::fromString($input['userId'])->getBytes());
    $session = $app->make('session')->driver('array');
    $session->start();
    $session->put(['login.id' => $user->getAuthIdentifier(), 'login.generation' => (int) $user->session_generation, 'login.started_at' => now()->timestamp, 'login.password_fingerprint' => hash('sha256', $user->password_hash)]);
    $request->setLaravelSession($session);
}
echo "ready\n";
flush();
if (trim(fgets(STDIN)) !== 'go') {
    exit(3);
}
try {
    if ($input['mode'] === 'reset') {
        $app->make(PasswordRecovery::class)->reset($input['data']);
    } else {
        $app->make(SecondFactorChallenge::class)->verify($request, $input['data']);
    }
    echo "accepted\n";
} catch (ValidationException) {
    echo "denied\n";
}
