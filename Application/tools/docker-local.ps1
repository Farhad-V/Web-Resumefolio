#requires -Version 7.4
[CmdletBinding()]
param(
    [Parameter(Position=0)][ValidateSet('Prepare','Up','Check','CheckIdentity','CheckGit','CheckContext','CheckMail','CheckRetry','SettleSubmissions','Down','Status')][string]$Action = 'Status',
    [ValidatePattern('^rf-local-[a-z0-9-]+$')][string]$ProjectName,
    [switch]$EnableLocalIdentity,
    [string]$ForgeAccountEmail
)
$ErrorActionPreference = 'Stop'
if ($EnableLocalIdentity -and ($Action -ne 'Up' -or [string]::IsNullOrWhiteSpace($ForgeAccountEmail))) {
    throw 'Local identity requires Up -EnableLocalIdentity -ForgeAccountEmail <existing active Core account>.'
}
if ($ForgeAccountEmail -and !$EnableLocalIdentity) { throw 'ForgeAccountEmail requires EnableLocalIdentity.' }
$projectRoot = Split-Path $PSScriptRoot -Parent
$repositoryRoot = Split-Path $projectRoot -Parent
$privateRoot = Join-Path $repositoryRoot '.local/docker-secrets'
if (-not $ProjectName) {
    $hash = [Convert]::ToHexString([Security.Cryptography.SHA256]::HashData([Text.Encoding]::UTF8.GetBytes($repositoryRoot.ToLowerInvariant())))
    $ProjectName = 'rf-local-' + $hash.Substring(0,8).ToLowerInvariant()
}
$names = foreach ($app in @('core','forge')) {
    foreach ($kind in @('app_key','test_key','root_password','dev_password','test_password')) { "${app}_${kind}" }
}
if ($Action -eq 'Prepare') {
    & git -C $repositoryRoot check-ignore --quiet '.local/docker-secrets/core_app_key'
    if ($LASTEXITCODE -ne 0) { throw 'Private Docker configuration must be ignored by Git.' }
    if (Test-Path $privateRoot) {
        foreach ($name in $names) {
            if (-not (Test-Path (Join-Path $privateRoot $name))) { throw 'Partial secret set exists; refusing to replace retained credentials.' }
        }
        Write-Output 'Existing local secrets preserved.'
        return
    }
    New-Item -ItemType Directory -Path $privateRoot | Out-Null
    if ($IsWindows) {
        $acl = [Security.AccessControl.DirectorySecurity]::new()
        $acl.SetAccessRuleProtection($true,$false)
        $identity = [Security.Principal.WindowsIdentity]::GetCurrent().Name
        $acl.AddAccessRule([Security.AccessControl.FileSystemAccessRule]::new($identity,'FullControl','ContainerInherit,ObjectInherit','None','Allow'))
        Set-Acl -LiteralPath $privateRoot -AclObject $acl
    } else { & chmod 700 $privateRoot }
    foreach ($name in $names) {
        $bytes = [Security.Cryptography.RandomNumberGenerator]::GetBytes(32)
        $value = if ($name.EndsWith('_key')) { 'base64:' + [Convert]::ToBase64String($bytes) } else { [Convert]::ToHexString($bytes) }
        $path = Join-Path $privateRoot $name
        [IO.File]::WriteAllText($path,$value,[Text.UTF8Encoding]::new($false))
        if (-not $IsWindows) { & chmod 600 $path }
    }
    Write-Output 'Independent local secrets generated; values were not printed.'
    return
}
$dockerCommand = Get-Command docker -ErrorAction SilentlyContinue
$dockerExecutable = if ($dockerCommand) { $dockerCommand.Source } else { $null }
if (-not $dockerExecutable -and $IsWindows) {
    foreach ($candidate in @('C:/Program Files/Docker/Docker/resources/bin/docker.exe', (Join-Path $env:LOCALAPPDATA 'Programs/DockerDesktop/resources/bin/docker.exe'))) {
        if (Test-Path $candidate) { $dockerExecutable = $candidate; break }
    }
}
if (-not $dockerExecutable) { throw 'Docker is unavailable. Install/start Docker Desktop with Linux containers first.' }
# Reject remote engines and accidental live contexts.
$endpoint = & $dockerExecutable context inspect --format '{{.Endpoints.docker.Host}}'
if ($LASTEXITCODE -ne 0 -or $endpoint -notmatch '^(npipe://|unix://)') { throw 'Only a local Docker engine is permitted.' }
if ($env:DOCKER_HOST -or $env:DOCKER_CONTEXT) { throw 'Unset Docker endpoint overrides before using this local helper.' }
$composeFiles = @('--file',(Join-Path $projectRoot 'compose.yaml'))
$previousLocalClient = $env:RF_LOCAL_IDENTITY_CLIENT
function Initialize-LocalIdentitySecrets {
    $identityRoot = Join-Path $privateRoot 'local-identity'
    $identityFiles = @('identity_private','identity_public','identity_status','actor_private','actor_manifest','client_id')
    if (!(Test-Path -LiteralPath $identityRoot)) {
        New-Item -ItemType Directory -Path $identityRoot | Out-Null
        if (!$IsWindows) { & chmod 700 $identityRoot; if ($LASTEXITCODE -ne 0) { throw 'Local identity directory protection failed.' } }
        $oauth = [Security.Cryptography.RSA]::Create(2048)
        $actor = [Security.Cryptography.RSA]::Create(2048)
        try {
            $encoding = [Text.UTF8Encoding]::new($false)
            $material = @{
                identity_private = $oauth.ExportPkcs8PrivateKeyPem()
                identity_public = $oauth.ExportSubjectPublicKeyInfoPem()
                identity_status = [Convert]::ToHexString([Security.Cryptography.RandomNumberGenerator]::GetBytes(32)).ToLowerInvariant()
                actor_private = $actor.ExportPkcs8PrivateKeyPem()
                actor_manifest = (@{keys=@(@{kid='local-actor-a';pem=$actor.ExportSubjectPublicKeyInfoPem();retiredAt=$null})} | ConvertTo-Json -Depth 5 -Compress)
                client_id = [guid]::NewGuid().ToString()
            }
            foreach ($name in $identityFiles) {
                [IO.File]::WriteAllText((Join-Path $identityRoot $name),$material[$name],$encoding)
            }
        } finally { $oauth.Dispose(); $actor.Dispose() }
    }
    foreach ($name in $identityFiles) {
        $path = Join-Path $identityRoot $name
        if (!(Test-Path -LiteralPath $path -PathType Leaf)) { throw 'Partial local identity configuration; refusing to replace retained material.' }
        if (!$IsWindows) {
            # Docker mounts require container-readable files; the parent is private.
            & chmod 644 $path
            if ($LASTEXITCODE -ne 0) { throw 'Local identity mount permission setup failed.' }
        }
    }
    if (!$IsWindows) {
        & chmod 700 $identityRoot
        if ($LASTEXITCODE -ne 0) { throw 'Local identity directory protection failed.' }
    }
    $client = [IO.File]::ReadAllText((Join-Path $identityRoot 'client_id')).Trim()
    if ($client -notmatch '^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$') { throw 'Invalid retained local identity client.' }
    $env:RF_LOCAL_IDENTITY_CLIENT = $client
}
function Invoke-Compose {
    & $dockerExecutable compose --project-directory $projectRoot @composeFiles --project-name $ProjectName @args
    if ($LASTEXITCODE -ne 0) { throw "Local Compose operation failed (exit $LASTEXITCODE)." }
}
function Test-LocalRetry {
    foreach ($scenario in @('retry','unknown')) {
        Get-Content (Join-Path $PSScriptRoot 'check-smtp-retry.php') -Raw | & $dockerExecutable compose --project-directory $projectRoot --file (Join-Path $projectRoot 'compose.yaml') --project-name $ProjectName exec -T core app-entrypoint php /dev/stdin $scenario
        if ($LASTEXITCODE -ne 0) { throw 'Local SMTP rejection/retry check failed.' }
    }
}

switch ($Action) {
    'Up' {
        foreach ($name in $names) { if (-not (Test-Path (Join-Path $privateRoot $name))) { throw 'Run Prepare first.' } }
        if ($EnableLocalIdentity) {
            Initialize-LocalIdentitySecrets
            $composeFiles += @('--file',(Join-Path $projectRoot 'compose.identity-local.yaml'))
        }
        try {
            Invoke-Compose config --quiet
            Invoke-Compose build
            # Stop an existing worker before initialization or migration.
            Invoke-Compose stop core-worker
            # Initialize shared storage through Core before starting its worker.
            Invoke-Compose up -d --wait core forge
            foreach ($database in @('core-db','forge-db')) { Invoke-Compose exec -T $database bash /docker-entrypoint-initdb.d/10-test-database.sh }
            foreach ($app in @('core','forge')) { Invoke-Compose exec -T $app app-entrypoint migrate }
            # Start queue processing only after migrations succeed.
            Invoke-Compose up -d --wait --no-deps core-worker
            if ($EnableLocalIdentity) {
                Invoke-Compose exec -T core app-entrypoint php artisan core:configure-local-identity -- $ForgeAccountEmail
                $response = Invoke-WebRequest 'http://127.0.0.1:8180/.well-known/jwks.json' -TimeoutSec 15
                if ($response.StatusCode -ne 200) { throw 'Local Core identity keys are unavailable.' }
                Write-Output 'Shared local sign-in enabled: http://127.0.0.1:8181/ (Continue with Core).'
            }
            Write-Output 'Local apps started: Core :8180; ProjectForge :8181.'
        } finally { $env:RF_LOCAL_IDENTITY_CLIENT = $previousLocalClient }
    }
    'CheckRetry' { Test-LocalRetry }
    'CheckIdentity' { & (Join-Path $PSScriptRoot 'check-identity-spike.ps1') -DockerExecutable $dockerExecutable -ProjectName $ProjectName }
    'CheckGit' { & (Join-Path $PSScriptRoot 'check-git-spike.ps1') -DockerExecutable $dockerExecutable -ProjectName $ProjectName }
    'CheckMail' { & (Join-Path $PSScriptRoot 'check-local-mail.ps1') -DockerExecutable $dockerExecutable -ProjectName $ProjectName }
    'CheckContext' { & (Join-Path $PSScriptRoot 'check-docker-context.ps1') -DockerExecutable $dockerExecutable }
    'Check' {
        # Do not let the synthetic test suite inherit a real local identity configuration.
        Invoke-Compose exec -T core sh -c 'if [ "${IDENTITY_LOCAL_LOOPBACK:-false}" = true ]; then echo "Run ordinary Up (without EnableLocalIdentity) before Check." >&2; exit 1; fi'
        & (Join-Path $PSScriptRoot 'check-docker-context.ps1') -DockerExecutable $dockerExecutable
        foreach ($app in @('core','forge')) { Invoke-Compose exec -T $app app-entrypoint check }
        foreach ($port in @(8180,8181)) {
            foreach ($path in @('/up','/')) {
                $response = Invoke-WebRequest "http://127.0.0.1:$port$path" -TimeoutSec 15
                if ($response.StatusCode -ne 200) { throw 'Local entry check failed.' }
            }
        }
        & (Join-Path $PSScriptRoot 'check-local-mail.ps1') -DockerExecutable $dockerExecutable -ProjectName $ProjectName
        Test-LocalRetry
        & (Join-Path $PSScriptRoot 'check-identity-spike.ps1') -DockerExecutable $dockerExecutable -ProjectName $ProjectName
        & (Join-Path $PSScriptRoot 'check-git-spike.ps1') -DockerExecutable $dockerExecutable -ProjectName $ProjectName
        & (Join-Path $PSScriptRoot 'check-provision-protocol.ps1') -DockerExecutable $dockerExecutable -ProjectName $ProjectName
        Write-Output 'Both isolated test suites, local HTTP entries, capture inboxes and SMTP retry checks passed.'
    }
    'Down' { Invoke-Compose down; Write-Output 'Local containers stopped; named data volumes retained.' }
    'SettleSubmissions' { Invoke-Compose exec -T core app-entrypoint submissions-once }
    'Status' { Invoke-Compose ps }
}
