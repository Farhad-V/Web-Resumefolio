<?php

use App\Services\GitStorageLedger;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || DB::selectOne('SELECT DATABASE() AS name')->name !== 'projectforge_test') {
    exit(2);
}
$input = json_decode(fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
config(['git_storage.global_bytes' => 150, 'git_storage.repository_bytes' => 150]);
echo "ready\n";
fflush(STDOUT);
if (trim(fgets(STDIN)) !== 'go') {
    exit(2);
}
try {
    $result = app(GitStorageLedger::class)->reserve($input['operation'], $input['repository'], 0, 100);
    if ($input['hold'] ?? false) {
        echo "committed\n";
        fflush(STDOUT);
        fgets(STDIN); // Parent kills this process; there is no cleanup finally.
        exit(2);
    }
    echo json_encode(['status' => 200, 'created' => $result['created']], JSON_THROW_ON_ERROR);
} catch (HttpException $e) {
    echo json_encode(['status' => $e->getStatusCode()]);
}
