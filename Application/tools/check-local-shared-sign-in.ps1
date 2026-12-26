#requires -Version 7.4
# Runs only on an ephemeral GitHub Actions VM after ordinary Docker verification.
$ErrorActionPreference = 'Stop'
$PSNativeCommandUseErrorActionPreference = $true
if ($env:GITHUB_ACTIONS -ne 'true' -or $env:RUNNER_ENVIRONMENT -ne 'github-hosted') { throw 'Synthetic local identity check requires a GitHub-hosted CI runner.' }
$projectRoot = Split-Path $PSScriptRoot -Parent
$root = Split-Path $projectRoot -Parent
$privateRoot = Join-Path $root '.local/docker-secrets'
if (!(Test-Path -LiteralPath $privateRoot)) { throw 'CI local secret directory missing.' }
$hash = [Convert]::ToHexString([Security.Cryptography.SHA256]::HashData([Text.Encoding]::UTF8.GetBytes($root.ToLowerInvariant())))
$project = 'rf-local-' + $hash.Substring(0,8).ToLowerInvariant()
$email = 'local-browser-' + [guid]::NewGuid().ToString('N') + '@example.test'
$password = [Convert]::ToHexString([Security.Cryptography.RandomNumberGenerator]::GetBytes(24)) + 'aA!'
# Only this unique synthetic user is inserted in the ephemeral CI development database.
$setup = @'
<?php
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment('local') || Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS name')->name !== 'resumefolio_core_dev') { exit(2); }
$email = getenv('RF_LOCAL_QA_EMAIL');
$password = getenv('RF_LOCAL_QA_PASSWORD');
if (!preg_match('/\Alocal-browser-[a-f0-9]{32}@example\.test\z/', $email) || strlen($password) < 24) { exit(2); }
$user = App\Models\User::factory()->create(['email_normalized'=>$email, 'password_hash'=>Illuminate\Support\Facades\Hash::make($password)]);
echo $user->getAuthIdentifier();
'@
try {
    $env:RF_LOCAL_QA_EMAIL = $email
    $env:RF_LOCAL_QA_PASSWORD = $password
    $subject = ($setup | docker compose --project-directory $projectRoot --file (Join-Path $projectRoot 'compose.yaml') --project-name $project exec -T -e RF_LOCAL_QA_EMAIL -e RF_LOCAL_QA_PASSWORD core app-entrypoint php /dev/stdin | Out-String).Trim()
    if ($subject -cnotmatch '^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$') { throw 'Synthetic Core subject missing.' }
    & (Join-Path $PSScriptRoot 'docker-local.ps1') Up -ProjectName $project -EnableLocalIdentity -ForgeAccountEmail $email
    node (Join-Path $PSScriptRoot 'browser-qa/local-shared-sign-in.test.cjs')
    # The first browser journey created the real Forge actor. Seed only isolated
    # CI metadata (not Git storage) and exercise actual issue/board endpoints.
    $env:RF_FORGE_QA_SUBJECT = $subject
    $fixture = (docker compose --project-directory $projectRoot --file (Join-Path $projectRoot 'compose.yaml') --project-name $project exec -T -e RF_FORGE_QA_SUBJECT -e RF_FORGE_QA_FIXTURE=github-hosted forge app-entrypoint php tests/Support/live-issue-fixture.php | Out-String).Trim()
    $null = $fixture | ConvertFrom-Json
    $env:RF_FORGE_QA_REPOSITORIES = $fixture
    node (Join-Path $PSScriptRoot 'browser-qa/forge-live-issues.test.cjs')
} finally {
    Remove-Item Env:RF_LOCAL_QA_EMAIL,Env:RF_LOCAL_QA_PASSWORD,Env:RF_FORGE_QA_SUBJECT,Env:RF_FORGE_QA_REPOSITORIES -ErrorAction SilentlyContinue
}
