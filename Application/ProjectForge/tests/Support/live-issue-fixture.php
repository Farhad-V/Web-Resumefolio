<?php

use App\Identity\LocalIdentity;
use App\Models\IdentityActor;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Metadata-only fixture in the ephemeral GitHub-hosted CI development stack.
// No Git storage or provisioning path is enabled or exercised by this fixture.
$subject = getenv('RF_FORGE_QA_SUBJECT');
if (getenv('RF_FORGE_QA_FIXTURE') !== 'github-hosted'
    || ! LocalIdentity::enabled()
    || DB::selectOne('SELECT DATABASE() AS name')->name !== 'projectforge_dev'
    || config('repository_provisioning.enabled') || config('repository_read.enabled') || config('git_authority.enabled')
    || ! is_string($subject) || ! Uuid::isValid($subject) || (string) Uuid::fromString($subject) !== $subject) {
    exit(2);
}

$result = DB::transaction(function () use ($subject) {
    // The browser must already have established this actor through real Core sign-in.
    $actor = IdentityActor::query()->where('issuer', LocalIdentity::CORE)
        ->where('core_subject', $subject)->where('active', true)->lockForUpdate()->sole();
    $other = Uuid::uuid7()->getBytes();
    DB::table('identity_actors')->insert([
        'id' => $other, 'issuer' => LocalIdentity::CORE, 'core_subject' => (string) Uuid::uuid7(),
        'active' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $repositories = [];
    foreach (['owner', 'reader', 'hidden'] as $role) {
        $id = Uuid::uuid7();
        $owner = $role === 'owner' ? $actor->id : $other;
        DB::table('repositories')->insert([
            'id' => $id->getBytes(), 'owner_id' => $owner, 'display_name' => 'Synthetic '.$role.' board',
            'storage_key' => 'ci-metadata-only-'.$id, 'state' => 'active',
            'next_issue_no' => $role === 'reader' ? 2 : 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('repository_grants')->insert(['repository_id' => $id->getBytes(), 'user_id' => $owner, 'role' => 'owner']);
        if ($role === 'reader') {
            DB::table('repository_grants')->insert(['repository_id' => $id->getBytes(), 'user_id' => $actor->id, 'role' => 'reader']);
        }
        $repositories[$role] = (string) $id;
    }
    $readerIssue = Uuid::uuid7();
    DB::table('issues')->insert([
        'id' => $readerIssue->getBytes(), 'repository_id' => Uuid::fromString($repositories['reader'])->getBytes(),
        'issue_no' => 1, 'title' => 'Synthetic read-only issue', 'body' => 'Reader fixture',
        'state' => 'todo', 'priority' => 'normal', 'version' => 1,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return [...$repositories, 'readerIssue' => (string) $readerIssue, 'actor' => (string) Uuid::fromBytes($actor->id)];
});

echo json_encode($result, JSON_THROW_ON_ERROR);
