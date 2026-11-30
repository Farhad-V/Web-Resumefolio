<?php

use App\Services\ProcessRunner;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || ! isset($argv[1]) || ! str_starts_with($argv[1], sys_get_temp_dir().'/rf-worker-')) {
    exit(2);
}
config(['process_budget.slots' => 1, 'process_budget.seconds' => 4]);
app(ProcessRunner::class)->run([PHP_BINARY, '-r', 'file_put_contents($argv[1], "running"); sleep(8);', $argv[1]]);
