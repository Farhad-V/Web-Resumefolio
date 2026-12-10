<?php

use App\Api\ApiProblem;
use App\Api\IssueInput;
use App\Models\IdentityActor;
use App\Services\IssueUpdate;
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
$request = Request::create('/synthetic', 'PATCH', [], [], [], ['CONTENT_TYPE' => 'application/json'],
    '{"expectedVersion":1,"state":"in_progress"}');
$payload = app(IssueInput::class)->update($request);
echo "ready\n";
flush();
try {
    $result = app(IssueUpdate::class)->update($actor, $input['repository'], $input['issue'], $payload, $input['key']);
} catch (ApiProblem $error) {
    $result = ['status' => $error->getStatusCode(), 'code' => $error->apiCode];
}
echo json_encode($result, JSON_THROW_ON_ERROR), PHP_EOL;
