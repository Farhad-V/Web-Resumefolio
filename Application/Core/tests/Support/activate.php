<?php

// Separate application process/connection for the real-MySQL race test.
use App\Services\AccountInvitations;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || config('database.connections.mysql.database') !== 'resumefolio_core_test') {
    exit(2);
}
$data = json_decode(fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
echo "ready\n";
flush();
if (trim(fgets(STDIN)) !== 'go') {
    exit(3);
}
try {
    $app->make(AccountInvitations::class)->activate($data['token'], $data['password']);
    echo "activated\n";
} catch (ValidationException) {
    echo "denied\n";
}
