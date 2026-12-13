#requires -Version 7.4
[CmdletBinding()]
param([string]$DockerExecutable = 'docker', [Parameter(Mandatory)][ValidatePattern('^rf-local-[a-z0-9-]+$')][string]$ProjectName,
    [switch]$HostNative, [string]$SshTarget, [string]$IdentityFile, [switch]$DisposableXfsVerification)
$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path $PSScriptRoot -Parent
$repositoryRoot = Split-Path $projectRoot -Parent
$fixtureRun = [Guid]::NewGuid().ToString()
$privateRoot = Join-Path $repositoryRoot ('.local/docker-secrets/identity-fixture-' + $fixtureRun)
$previousIdentityRun = $env:IDENTITY_FIXTURE_RUN
$previousSecretRoot = $env:IDENTITY_FIXTURE_SECRET_ROOT
$previousGitNetwork = $env:GIT_AUTHORITY_NETWORK
$env:IDENTITY_FIXTURE_RUN = $fixtureRun
$env:IDENTITY_FIXTURE_SECRET_ROOT = $privateRoot
$composeArguments = @('compose','--project-directory',$projectRoot,'--file',(Join-Path $projectRoot 'compose.yaml'),'--file',(Join-Path $projectRoot 'compose.identity-spike.yaml'),'--project-name',$ProjectName)
if ($HostNative) {
    if (!$DisposableXfsVerification -or !$SshTarget -or !$IdentityFile) { throw 'Host mode needs explicit disposable scope and SSH target/key path.' }
    if ($env:DOCKER_HOST -or $env:DOCKER_CONTEXT) { throw 'Host verification refuses Docker endpoint overrides.' }
    $endpoint=& $DockerExecutable context inspect --format '{{.Endpoints.docker.Host}}'
    if ($LASTEXITCODE -ne 0 -or $endpoint -notmatch '^(npipe://|unix://)') { throw 'Host verification requires the local test Docker engine.' }
    $composeArguments += @('--file',(Join-Path $projectRoot 'compose.identity-host-native.yaml'))
}
function Invoke-IdentityCompose {
    & $DockerExecutable @composeArguments @args
    if ($LASTEXITCODE -ne 0) { throw 'Isolated identity fixture operation failed.' }
}
function Core-Fixture([string]$Action) {
    @{run=$fixtureRun;action=$Action} | ConvertTo-Json -Compress | & $DockerExecutable @composeArguments exec -T core app-entrypoint identity-fixture
    if ($LASTEXITCODE -ne 0) { throw "Core identity fixture failed: $Action" }
}
function Forge-Phase([string]$Phase, $Setup = $null) {
    $payload = if ($Setup) { $Setup } else { @{run=$fixtureRun} }
    $payload['phase'] = $Phase
    $result = $payload | ConvertTo-Json -Depth 12 -Compress | & $DockerExecutable @composeArguments exec -T identity-forge app-entrypoint identity-fixture
    if ($LASTEXITCODE -ne 0) { throw "Forge identity fixture failed: $Phase" }
    $summary = ($result -join "`n") | ConvertFrom-Json
    Write-Output "Identity phase $Phase passed: $($summary.checks) checks."
}
function Invoke-CoreConsumer([string]$Certificate, [string]$Revision) {
    $payload = @{
        run=$fixtureRun
        users=$consumerUsers
        certificate=$Certificate
        revision=$Revision
    }
    Forge-Phase 'consumer_ca_setup' @{run=$fixtureRun;certificate=$Certificate}
    try {
        $result = $payload | ConvertTo-Json -Depth 8 -Compress |
            & $DockerExecutable @composeArguments exec -T identity-core app-entrypoint php /app/tests/Support/forge-consumer-connected.php
        if ($LASTEXITCODE -ne 0) { throw 'Real Core consumer verification failed.' }
        $summary = ($result -join "`n") | ConvertFrom-Json
        Write-Output "Core consumer connected passed: $($summary.checks) checks."
    } finally {
        Forge-Phase 'consumer_ca_cleanup'
    }
}
$created = $false
$servers = $false
$ownedSecrets = $false
$retainHostFixture = $false
try {
    if (Test-Path -LiteralPath $privateRoot) { throw 'Refusing to overwrite an existing identity fixture secret directory.' }
    New-Item -ItemType Directory -Path $privateRoot | Out-Null
    $ownedSecrets = $true
    if (!$IsWindows) { & chmod 700 $privateRoot; if ($LASTEXITCODE -ne 0) { throw 'Fixture directory permission setup failed.' } }
    # One checkout/project owns this serialized fixture. Remove only its two
    # synthetic app servers, never the ordinary apps/databases or volumes.
    # Configuration needs secret files to exist before Compose parses it.
    foreach ($name in @('identity_private','identity_public','identity_status','git_ledger','native_broker','actor_private','actor_manifest')) {
        $path = Join-Path $privateRoot $name
        if (!(Test-Path -LiteralPath $path)) { [IO.File]::WriteAllText($path,'fixture-not-initialized',[Text.UTF8Encoding]::new($false)) }
    }
    Invoke-IdentityCompose rm --stop --force identity-core identity-forge | Out-Null
    $generate = @'
<?php
$key=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
openssl_pkey_export($key,$private);
file_put_contents('/tmp/identity-spike-private.pem',$private);
file_put_contents('/tmp/identity-spike-public.pem',openssl_pkey_get_details($key)['key']);
file_put_contents('/tmp/identity-spike-status',bin2hex(random_bytes(32)));
chmod('/tmp/identity-spike-private.pem',0600);
chmod('/tmp/identity-spike-status',0600);
file_put_contents('/tmp/git-ledger-secret',bin2hex(random_bytes(32)));
chmod('/tmp/git-ledger-secret',0600);
file_put_contents('/tmp/native-broker-secret',bin2hex(random_bytes(32)));
chmod('/tmp/native-broker-secret',0600);
$actor=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
openssl_pkey_export($actor,$actorPrivate);
file_put_contents('/tmp/identity-actor-private.pem',$actorPrivate);
file_put_contents('/tmp/identity-actor-manifest.json',json_encode(['keys'=>[['kid'=>'fixture-actor-a','pem'=>openssl_pkey_get_details($actor)['key'],'retiredAt'=>null]]],JSON_THROW_ON_ERROR));
chmod('/tmp/identity-actor-private.pem',0600);
'@
    $generate | & $DockerExecutable @composeArguments exec -T core app-entrypoint php /dev/stdin
    if ($LASTEXITCODE -ne 0) { throw 'Synthetic identity key generation failed.' }
    $coreId = (& $DockerExecutable @composeArguments ps -q core).Trim()
    if (!$coreId) { throw 'Ordinary Core container is unavailable.' }
    foreach ($pair in @(@('identity-spike-private.pem','identity_private'),@('identity-spike-public.pem','identity_public'),@('identity-spike-status','identity_status'),@('git-ledger-secret','git_ledger'),@('native-broker-secret','native_broker'),@('identity-actor-private.pem','actor_private'),@('identity-actor-manifest.json','actor_manifest'))) {
        & $DockerExecutable cp "${coreId}:/tmp/$($pair[0])" (Join-Path $privateRoot $pair[1])
        if ($LASTEXITCODE -ne 0) { throw 'Synthetic key mount preparation failed.' }
        if (!$IsWindows) {
            # Same synthetic-runner mount convention as the existing CI helper;
            # the parent remains 0700 and the files never enter the build context.
            & chmod 644 (Join-Path $privateRoot $pair[1])
            if ($LASTEXITCODE -ne 0) { throw 'Synthetic mount permission setup failed.' }
        }
    }
    $setupJson = Core-Fixture 'setup'
    $setup = ($setupJson -join "`n") | ConvertFrom-Json -AsHashtable
    $consumerUsers = $setup['users']
    $created = $true
    Invoke-IdentityCompose up -d --wait identity-core identity-forge | Out-Null
    $servers = $true
    Forge-Phase 'allowed' $setup
    Forge-Phase 'repository_create'
    # Rotate only this run's synthetic actor key; OAuth material is unchanged.
    Forge-Phase 'jwks_before'
    $actorPrivatePath = Join-Path $privateRoot 'actor_private'
    $actorManifestPath = Join-Path $privateRoot 'actor_manifest'
    $originalPrivate = [IO.File]::ReadAllText($actorPrivatePath)
    $originalManifest = [IO.File]::ReadAllText($actorManifestPath)
    $previousActorKid = $env:IDENTITY_FIXTURE_ACTOR_KID
    $makeActor = @(
        '<?php',
        '$key=openssl_pkey_new(["private_key_bits"=>2048,"private_key_type"=>OPENSSL_KEYTYPE_RSA]);',
        'if ($key === false || !openssl_pkey_export($key,$private)) { exit(2); }',
        'echo json_encode(["private"=>$private,"public"=>openssl_pkey_get_details($key)["key"]],JSON_THROW_ON_ERROR);'
    ) -join "`n"
    $material = $makeActor | & $DockerExecutable @composeArguments exec -T core app-entrypoint php /dev/stdin
    if ($LASTEXITCODE -ne 0) { throw 'Synthetic rotation key generation failed.' }
    $material = ($material -join "`n") | ConvertFrom-Json
    try {
        $retiredAt = [DateTimeOffset]::UtcNow.ToUnixTimeSeconds()
        $oldKey = ($originalManifest | ConvertFrom-Json).keys[0]
        $overlap = @{keys=@(
            @{kid='fixture-actor-a';pem=$oldKey.pem;retiredAt=$retiredAt},
            @{kid='fixture-actor-b';pem=$material.public;retiredAt=$null}
        )}
        [IO.File]::WriteAllText($actorPrivatePath,$material.private,[Text.UTF8Encoding]::new($false))
        [IO.File]::WriteAllText($actorManifestPath,($overlap | ConvertTo-Json -Depth 6 -Compress),[Text.UTF8Encoding]::new($false))
        $env:IDENTITY_FIXTURE_ACTOR_KID = 'fixture-actor-b'
        Invoke-IdentityCompose up -d --wait --force-recreate identity-core | Out-Null
        Forge-Phase 'jwks_overlap'
        # Advance only the synthetic manifest retirement timestamp, never host time.
        $overlap.keys[0].retiredAt = [DateTimeOffset]::UtcNow.ToUnixTimeSeconds() - 301
        [IO.File]::WriteAllText($actorManifestPath,($overlap | ConvertTo-Json -Depth 6 -Compress),[Text.UTF8Encoding]::new($false))
        Invoke-IdentityCompose up -d --wait --force-recreate identity-core | Out-Null
        Forge-Phase 'jwks_retired'
    } finally {
        [IO.File]::WriteAllText($actorPrivatePath,$originalPrivate,[Text.UTF8Encoding]::new($false))
        [IO.File]::WriteAllText($actorManifestPath,$originalManifest,[Text.UTF8Encoding]::new($false))
        $env:IDENTITY_FIXTURE_ACTOR_KID = $previousActorKid
        $material = $null
        $originalPrivate = $null
        Invoke-IdentityCompose up -d --wait --force-recreate identity-core | Out-Null
    }
    # These are independent suites with a run-specific cache prefix. Reset only
    # their own limiter records at suite boundaries, never global cache/policy.
    Core-Fixture 'reset_limits' | Out-Null
    Forge-Phase 'reset_limits'
    Forge-Phase 'git_setup'
    Forge-Phase 'issue_verify'
    try {
        Core-Fixture 'entitlement_off' | Out-Null
        Forge-Phase 'issue_denied'
    } finally {
        Core-Fixture 'entitlement_on' | Out-Null
    }
    try {
        Invoke-IdentityCompose stop identity-core | Out-Null
        Forge-Phase 'issue_unavailable'
    } finally {
        Invoke-IdentityCompose up -d --wait identity-core | Out-Null
    }
    Core-Fixture 'reset_limits' | Out-Null
    Forge-Phase 'reset_limits'
    $exported = @{run=$fixtureRun;phase='git_export'} | ConvertTo-Json -Compress | & $DockerExecutable @composeArguments exec -T identity-forge app-entrypoint identity-fixture
    if ($LASTEXITCODE -ne 0) { throw 'Real Git credential fixture export failed.' }
    $gitSetup = ($exported -join "`n") | ConvertFrom-Json -AsHashtable
    $env:GIT_AUTHORITY_NETWORK = "${ProjectName}_identity-spike"
    $authorityControl = {
        param($change)
        if ($change.ContainsKey('read_verify')) {
            Forge-Phase 'read_verify' @{run=$fixtureRun;revision=$change['revision'];certificate=$change['certificate']}
            Invoke-CoreConsumer $change['certificate'] $change['revision']
        } elseif ($change.ContainsKey('native_uncertain')) {
            Forge-Phase 'native_uncertain' @{run=$fixtureRun;beforeBytes=$change['beforeBytes']}
        } elseif ($change.ContainsKey('native_receipt')) {
            Forge-Phase 'native_receipt' @{run=$fixtureRun;receipt=$change['receipt'];bytes=$change['bytes']}
        } elseif ($change.ContainsKey('native_verify')) {
            Forge-Phase 'native_verify' @{run=$fixtureRun;bytes=$change['bytes'];operations=$change['operations']}
        } elseif ($change.ContainsKey('quota_state')) {
            Forge-Phase 'quota_verify' @{run=$fixtureRun;state=$change['quota_state'];bytes=$change['bytes']}
        } elseif ($change.ContainsKey('reset_limits')) {
            Core-Fixture 'reset_limits' | Out-Null
            Forge-Phase 'reset_limits'
        } elseif ($change.ContainsKey('active')) {
            Core-Fixture $(if ($change['active']) {'activate'} else {'suspend'}) | Out-Null
        } elseif ($change.ContainsKey('entitled')) {
            Core-Fixture $(if ($change['entitled']) {'entitlement_on'} else {'entitlement_off'}) | Out-Null
        } elseif ($change.ContainsKey('available')) {
            if ($change['available']) { Invoke-IdentityCompose up -d --wait identity-core | Out-Null } else { Invoke-IdentityCompose stop identity-core | Out-Null }
        } elseif ($change.ContainsKey('generation')) {
            Core-Fixture 'generation' | Out-Null
        } else {
            $request = @{run=$fixtureRun;phase='git_control';change=$change}
            $result = $request | ConvertTo-Json -Depth 6 -Compress | & $DockerExecutable @composeArguments exec -T identity-forge app-entrypoint identity-fixture
            if ($LASTEXITCODE -ne 0) { throw 'Real Forge authority fixture control failed.' }
            $controlSummary = ($result -join "`n") | ConvertFrom-Json
            Write-Output "Forge authority control passed: $($controlSummary.checks) checks."
        }
    }
    if ($HostNative) {
        $setupAuthority = {
            param($store)
            Forge-Phase 'native_setup' @{run=$fixtureRun;host=$store} | Out-Host
            $exported = @{run=$fixtureRun;phase='native_export'} | ConvertTo-Json -Compress | & $DockerExecutable @composeArguments exec -T identity-forge app-entrypoint identity-fixture
            if ($LASTEXITCODE -ne 0) { throw 'Host native broker fixture export failed.' }
            return (($exported -join "`n") | ConvertFrom-Json -AsHashtable)
        }
        & (Join-Path $PSScriptRoot 'check-host-https.ps1') -SshTarget $SshTarget -IdentityFile $IdentityFile -DisposableXfsVerification -SetupAuthority $setupAuthority -AuthorityControl $authorityControl
    } else {
        Forge-Phase 'native_setup'
        $exported = @{run=$fixtureRun;phase='native_export'} | ConvertTo-Json -Compress | & $DockerExecutable @composeArguments exec -T identity-forge app-entrypoint identity-fixture
        if ($LASTEXITCODE -ne 0) { throw 'Native broker fixture export failed.' }
        $nativeSetup = ($exported -join "`n") | ConvertFrom-Json -AsHashtable
        & (Join-Path $PSScriptRoot 'check-git-spike.ps1') -DockerExecutable $DockerExecutable -ProjectName $ProjectName -AuthoritySetup $nativeSetup -AuthorityControl $authorityControl -NativeMode
    }
    Core-Fixture 'reset_limits' | Out-Null
    Forge-Phase 'reset_limits'
    & (Join-Path $PSScriptRoot 'check-git-spike.ps1') -DockerExecutable $DockerExecutable -ProjectName $ProjectName -AuthoritySetup $gitSetup -AuthorityControl $authorityControl
    Core-Fixture 'reset_limits' | Out-Null
    Forge-Phase 'reset_limits'
    Forge-Phase 'quota_setup'
    $exported = @{run=$fixtureRun;phase='quota_export'} | ConvertTo-Json -Compress | & $DockerExecutable @composeArguments exec -T identity-forge app-entrypoint identity-fixture
    if ($LASTEXITCODE -ne 0) { throw 'Ledger fixture export failed.' }
    $quotaSetup = ($exported -join "`n") | ConvertFrom-Json -AsHashtable
    & (Join-Path $PSScriptRoot 'check-git-spike.ps1') -DockerExecutable $DockerExecutable -ProjectName $ProjectName -AuthoritySetup $quotaSetup -AuthorityControl $authorityControl -LedgerMode
    Core-Fixture 'reset_limits' | Out-Null
    Forge-Phase 'reset_limits'
    # The Git generation-denial phase intentionally invalidated the old identity
    # contexts. Re-establish current SSO before the existing revocation journey.
    Forge-Phase 'readmit'
    Core-Fixture 'entitlement_off' | Out-Null
    Forge-Phase 'denied'
    Core-Fixture 'entitlement_on' | Out-Null
    Forge-Phase 'readmit'
    Core-Fixture 'generation' | Out-Null
    Forge-Phase 'denied'
    Forge-Phase 'readmit'
    Forge-Phase 'core_logout'
    Forge-Phase 'readmit'
    Core-Fixture 'suspend' | Out-Null
    Forge-Phase 'denied'
    Core-Fixture 'activate' | Out-Null
    Forge-Phase 'readmit'
    Forge-Phase 'unentitled'
    Forge-Phase 'readmit'
    Invoke-IdentityCompose stop identity-core | Out-Null
    Forge-Phase 'unavailable'
    Write-Output 'Real isolated Core/Forge identity journey passed; native Git remains disabled and G2 remains pending.'
} catch {
    $retainHostFixture = $_.Exception.Data.Contains('RetainHostFixture')
    throw
} finally {
    if ($retainHostFixture) { throw 'Host quiescence unconfirmed: preserve the attributed identity containers, SQL context and private fixture keys for inspection.' }
    $cleanupFailed = $false
    if ($servers) {
        try { Forge-Phase 'cleanup' } catch { $cleanupFailed = $true; Write-Warning 'Forge fixture cleanup needs reconciliation.' }
    }
    if ($created) {
        try { Core-Fixture 'cleanup' | Out-Null } catch { $cleanupFailed = $true; Write-Warning 'Core fixture cleanup needs reconciliation.' }
    }
    Invoke-IdentityCompose rm --stop --force identity-core identity-forge | Out-Null
    if ($ownedSecrets) {
        foreach ($name in @('identity_private','identity_public','identity_status','git_ledger','native_broker','actor_private','actor_manifest')) {
            $path = Join-Path $privateRoot $name
            if (Test-Path -LiteralPath $path) { Remove-Item -LiteralPath $path -Force }
        }
        Remove-Item -LiteralPath $privateRoot -Force
    }
    $env:IDENTITY_FIXTURE_RUN = $previousIdentityRun
    $env:IDENTITY_FIXTURE_SECRET_ROOT = $previousSecretRoot
    $env:GIT_AUTHORITY_NETWORK = $previousGitNetwork
    if ($cleanupFailed) { throw 'Synthetic identity fixture cleanup needs reconciliation.' }
}
