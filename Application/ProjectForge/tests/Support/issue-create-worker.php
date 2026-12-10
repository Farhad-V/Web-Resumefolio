<?php

use App\Api\IssueInput;
use App\Models\IdentityActor;
use App\Services\IssueCreate;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || DB::selectOne('SELECT DATABASE() AS name')->name !== 'projectforge_test') {
    exit(2);
}
$input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$actor = IdentityActor::query()->whereKey(Uuid::fromString($input['actor'])->getBytes())->sole();
$request = Request::create('/synthetic', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'],
    json_encode(['title' => 'Concurrent synthetic issue', 'body' => ''], JSON_THROW_ON_ERROR));
$payload = app(IssueInput::class)->create($request);
echo "ready\n";
flush();
$result = app(IssueCreate::class)->create($actor, $input['repository'], $payload, 'same-concurrent-key');
echo json_encode($result, JSON_THROW_ON_ERROR), PHP_EOL;
