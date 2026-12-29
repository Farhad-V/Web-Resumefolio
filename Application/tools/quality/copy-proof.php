<?php
// Private fixture bridge for offline copy recovery. Never invoked by an HTTP route.
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Artifact;
use App\Models\User;
use App\Services\StorageReservations;
use App\Support\CopyRecoveryTarget;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

set_exception_handler(function (Throwable $error) {
    // Keep proof, credentials and model contents out of logs.
    fwrite(STDERR, 'Copy recovery failed closed: '.get_class($error)."\n");
    exit(1);
});
$run = getenv('QUALITY_RUN');
$operation = $argv[1] ?? '';
if (!preg_match('/\A[a-f0-9]{32}\z/', (string)$run)
    || !CopyRecoveryTarget::recognized('testing', 'resumefolio_core_test')) exit(2);
$storage = app(StorageReservations::class);
$artifacts = Artifact::query()->where('state', 'usable')->orderBy('id')->get();
if ($operation === 'export') {
    $snapshot = $argv[2] ?? '';
    if (!Uuid::isValid($snapshot)) exit(2);
    $records = [];
    foreach ($artifacts as $artifact) {
        $owner = User::findOrFail($artifact->owner_id);
        $id = (string)Uuid::fromBytes($artifact->id);
        $records[] = ['owner'=>$owner->getAuthIdentifier(), 'artifact'=>$id,
            'proof'=>$storage->artifactCopyProof($owner, $id, $snapshot)];
    }
    echo json_encode(['format'=>'quality-copy-v1', 'run'=>$run, 'snapshot'=>$snapshot, 'records'=>$records], JSON_THROW_ON_ERROR);
    exit;
}
if ($operation !== 'apply' || getenv('QUALITY_RESTORED') !== 'true') exit(2);
$target = $argv[2] ?? '';
$review = $argv[3] ?? '';
CopyRecoveryTarget::maintenance($target);
$input = stream_get_contents(STDIN, 16777217);
if (strlen($input) > 16777216) exit(2);
$bundle = json_decode($input, true, 16, JSON_THROW_ON_ERROR);
abort_unless(($bundle['format'] ?? null) === 'quality-copy-v1' && ($bundle['run'] ?? null) === $run
    && is_string($bundle['snapshot'] ?? null) && Uuid::isValid($bundle['snapshot']) && is_array($bundle['records'] ?? null), 409);
$records = $bundle['records'];
$expected = $artifacts->map(fn ($artifact) => (string)Uuid::fromBytes($artifact->id))->all();
$supplied = array_column($records, 'artifact');
sort($expected);sort($supplied);
abort_unless($expected === $supplied && count($records) === count($artifacts), 409, 'Proof coverage differs from the restored usable artifacts.');
$previews = [];
// Every artifact previews successfully before the first write. An apply failure keeps maintenance on.
foreach ($records as $record) {
    abort_unless(is_string($record['owner'] ?? null) && is_string($record['artifact'] ?? null) && is_string($record['proof'] ?? null), 409);
    $owner = User::findOrFail(Uuid::fromString($record['owner'])->getBytes());
    $preview = $storage->recoverArtifactCopy($owner, $record['artifact'], $record['proof'], $target, null, false, $review);
    abort_unless($preview['snapshotId'] === $bundle['snapshot'], 409);
    $previews[] = [$owner, $record, $preview];
}
$receipts = [];
foreach ($previews as [$owner, $record, $preview]) {
    $result = $storage->recoverArtifactCopy($owner, $record['artifact'], $record['proof'], $target, $preview['previewToken'], true, $review);
    unset($result['previewToken']);
    $receipts[] = $result;
}
echo json_encode(['run'=>$run, 'snapshot'=>$bundle['snapshot'], 'target'=>$target, 'review'=>$review, 'receipts'=>$receipts], JSON_THROW_ON_ERROR);
