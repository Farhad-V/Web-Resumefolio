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
App\Models\User::factory()->create(['email_normalized'=>$email, 'password_hash'=>Illuminate\Support\Facades\Hash::make($password)]);
'@
try {
    $env:RF_LOCAL_QA_EMAIL = $email
    $env:RF_LOCAL_QA_PASSWORD = $password
    $setup | docker compose --project-directory $projectRoot --file (Join-Path $projectRoot 'compose.yaml') --project-name $project exec -T -e RF_LOCAL_QA_EMAIL -e RF_LOCAL_QA_PASSWORD core app-entrypoint php /dev/stdin
    & (Join-Path $PSScriptRoot 'docker-local.ps1') Up -ProjectName $project -EnableLocalIdentity -ForgeAccountEmail $email
    node (Join-Path $PSScriptRoot 'browser-qa/local-shared-sign-in.test.cjs')
} finally {
    Remove-Item Env:RF_LOCAL_QA_EMAIL,Env:RF_LOCAL_QA_PASSWORD -ErrorAction SilentlyContinue
}
