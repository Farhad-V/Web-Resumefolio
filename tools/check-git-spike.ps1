#requires -Version 7.4
[CmdletBinding()]
param([string]$DockerExecutable = 'docker', [Parameter(Mandatory)][ValidatePattern('^rf-local-[a-z0-9-]+$')][string]$ProjectName,
    [hashtable]$AuthoritySetup, [scriptblock]$AuthorityControl, [switch]$LedgerMode, [switch]$NativeMode)
$ErrorActionPreference = 'Stop'
$root = Split-Path $PSScriptRoot -Parent
$compose = @('compose','--project-directory',$root,'--file',(Join-Path $root 'compose.git-spike.yaml'),'--project-name',"$ProjectName-git")
if ($AuthoritySetup) {
    if (!$AuthorityControl -or !$env:GIT_AUTHORITY_NETWORK) { throw 'Real authority fixture configuration missing.' }
    $compose += @('--file',(Join-Path $root 'compose.git-authority-spike.yaml'))
}
if ($LedgerMode) {
    if (!$AuthoritySetup) { throw 'Ledger mode requires real authority.' }
    $compose += @('--file',(Join-Path $root 'compose.git-ledger-spike.yaml'))
}
if ($NativeMode) {
    if (!$AuthoritySetup -or $LedgerMode) { throw 'Native mode requires real authority and a separate fixture run.' }
    $compose += @('--file',(Join-Path $root 'compose.git-native-spike.yaml'))
}
function Invoke-GitCompose {
    & $DockerExecutable @compose @args
    $fixtureExit = $LASTEXITCODE
    if ($fixtureExit -ne 0) {
        # Capture only the synthetic canary initializer before finally removes it.
        # Its diagnostics contain no application credentials or transport payload.
        & $DockerExecutable @compose logs --no-color --tail 40 isolation-seed | Out-Host
        throw "Synthetic Git fixture operation failed (exit $fixtureExit)."
    }
}
function Set-Policy($Change) {
    if ($AuthoritySetup) { & $AuthorityControl $Change; return }
    $Change | ConvertTo-Json -Compress | & $DockerExecutable @compose exec -T git-server python3 /opt/git-spike/control.py state
    if ($LASTEXITCODE -ne 0) { throw 'Synthetic Git policy control failed.' }
}
function Get-Observation {
    $result = Invoke-GitCompose exec -T git-worker python3 /opt/git-spike/control.py inspect
    return ($result -join "`n") | ConvertFrom-Json
}
function Invoke-Phase([string]$Phase, $Payload = @{}) {
    $Payload['phase'] = $Phase
    $result = $Payload | ConvertTo-Json -Depth 10 -Compress | & $DockerExecutable @compose exec -T git-client python3 /opt/git-spike/client.py
    if ($LASTEXITCODE -ne 0) { throw "Synthetic HTTPS Git phase failed: $Phase" }
    $summary = ($result -join "`n") | ConvertFrom-Json
    Write-Output "HTTPS Git phase $Phase passed: $($summary.checks) checks."
}
function Concurrency-Phase([string]$Phase) {
    $result = Invoke-GitCompose exec -T git-client python3 /opt/git-spike/concurrency-client.py $Phase
    $summary = ($result -join "`n") | ConvertFrom-Json
    Write-Output "Native concurrency phase $Phase passed: $($summary.checks) checks."
}
function Native-Control {
    Invoke-GitCompose exec -T git-worker python3 /opt/git-spike/control.py @args
}
function Test-NativeConcurrency {
    if ($AuthoritySetup) { & $AuthorityControl @{reset_limits=$true} }
    Concurrency-Phase 'race-prepare'
    Native-Control arm 2 2
    Concurrency-Phase 'race-start'
    $barriers = (Native-Control await 2 | Out-String) | ConvertFrom-Json
    $held = Get-Observation
    if ($barriers.ready -ne 2 -or !$barriers.sameOldDistinctNew -or $held.reservations -ne 2 -or $held.reservedBytes -ne 8388608) { throw 'Ref race was not simultaneously held with the same old ref.' }
    Native-Control release
    Concurrency-Phase 'race-result'
    Native-Control await-idle
    Native-Control reset

    Concurrency-Phase 'inflight-prepare'
    Native-Control arm 1 2
    Concurrency-Phase 'inflight-start'
    Native-Control await 1 | Out-Null
    if ($AuthoritySetup) { & $AuthorityControl @{revoke_inflight=$true} } else { Invoke-GitCompose exec -T git-server python3 /opt/git-spike/control.py revoke-inflight | Out-Null }
    Native-Control release
    Concurrency-Phase 'inflight-result'
    Native-Control await-idle
    Native-Control reset

    Concurrency-Phase 'quota-prepare'
    Native-Control arm 2 1
    Concurrency-Phase 'quota-start'
    Native-Control await 1 | Out-Null
    Concurrency-Phase 'quota-wait'
    $held = Get-Observation
    if ($held.reservations -ne 1 -or $held.reservedBytes -ne 4194304) { throw 'Fixture temporary reservations oversubscribed.' }
    Native-Control release
    Concurrency-Phase 'quota-result'
    Native-Control await-idle
    Native-Control reset
    Concurrency-Phase 'quota-retry'
    Native-Control await-idle

    Concurrency-Phase 'crash-prepare'
    Native-Control arm 1 1
    Concurrency-Phase 'crash-start'
    Native-Control await 1 | Out-Null
    Native-Control kill
    Concurrency-Phase 'crash-result'
    Native-Control await-uncertain
    $before = Get-Observation
    if ($before.reservations -ne 1 -or $before.reservedBytes -ne 4194304) { throw 'Killed receive falsely released its reservation.' }
    Concurrency-Phase 'crash-blocked'
    $after = Get-Observation
    if ($after.receiveStarts -ne $before.receiveStarts) { throw 'Uncertain reservation admitted another receive.' }
    Native-Control reconcile
    Native-Control reset
    Concurrency-Phase 'crash-retry'
    Native-Control await-idle
    $final = Get-Observation
    if ($final.reservations -ne 0 -or !$final.isolationPassed -or $final.isolationChecked -lt 4) { throw 'Native isolation or cleanup evidence missing.' }
    Write-Output 'Native isolation: actual receive-hook UID/environment/mount and Core/Forge canary permission checks passed.'
    if ($AuthoritySetup) { & $AuthorityControl @{reset_limits=$true} }
}
try {
    Invoke-GitCompose up --build -d --wait | Out-Null
    $setupJson = Invoke-GitCompose exec -T git-server python3 /opt/git-spike/control.py setup
    $setup = ($setupJson -join "`n") | ConvertFrom-Json -AsHashtable
    if ($AuthoritySetup) { $setup['tokens'] = $AuthoritySetup['tokens'] }
    if ($NativeMode) {
        @{ledgerSecret=$AuthoritySetup['ledgerSecret'];nativeKey=$AuthoritySetup['nativeKey']} | ConvertTo-Json -Compress | & $DockerExecutable @compose exec -T git-server python3 /opt/git-spike/control.py native-setup
        if ($LASTEXITCODE -ne 0) { throw 'Gateway-only native broker key setup failed.' }
    }
    if ($LedgerMode) {
        @{secret=$AuthoritySetup['ledgerSecret']} | ConvertTo-Json -Compress | & $DockerExecutable @compose exec -T git-server python3 /opt/git-spike/control.py ledger-setup
        if ($LASTEXITCODE -ne 0) { throw 'Gateway-only ledger credential setup failed.' }
        $setup | ConvertTo-Json -Depth 10 -Compress | & $DockerExecutable @compose exec -T git-client python3 /opt/git-spike/ledger-client.py setup
        if ($LASTEXITCODE -ne 0) { throw 'Ledger client setup failed.' }
        Concurrency-Phase 'crash-prepare'
        Native-Control arm 1 1
        Concurrency-Phase 'crash-start'
        Native-Control await 1 | Out-Null
        Native-Control kill
        Concurrency-Phase 'crash-result'
        Native-Control await-uncertain
        Concurrency-Phase 'crash-blocked'
        & $AuthorityControl @{quota_state='uncertain'}
        Native-Control reconcile
        $reconciled = (Invoke-GitCompose exec -T git-server python3 /opt/git-spike/control.py ledger-reconcile | Out-String) | ConvertFrom-Json
        if ($reconciled.reconciled -ne 1) { throw 'Durable reservation recovery was not exercised.' }
        Native-Control reset
        Concurrency-Phase 'crash-retry'
        Native-Control await-idle
        $final = Get-Observation
        if ($final.reservations -ne 0 -or !$final.isolationPassed) { throw 'Ledger worker isolation/cleanup missing.' }
        & $AuthorityControl @{quota_state='settled';bytes=$final.storedBytes}
        Write-Output 'Durable SQL ledger: native receive, uncertain charge, blocked retry, confirmed cleanup and retry passed.'
        return
    }
    Invoke-Phase 'allowed' $setup
    if (!$NativeMode) { Test-NativeConcurrency }
    $baseline = Get-Observation
    if ($baseline.hookExecuted -or $baseline.refs.Count -ne 1) { throw 'Unexpected synthetic native ref or hook outcome.' }
    if ($NativeMode) {
        $revision = ($baseline.refs[0] -split ' ')[0]
        if ($revision -notmatch '^[a-f0-9]{40}$') { throw 'Read fixture requires an observed immutable revision.' }
        & $AuthorityControl @{read_verify=$true;revision=$revision;certificate=$setup['certificate']}
    }
    foreach ($case in @(@{active=$false},@{entitled=$false},@{read=$false},@{available=$false})) {
        $before = Get-Observation
        Set-Policy $case
        $status = if ($case.ContainsKey('available')) {503} else {403}
        Invoke-Phase 'deny' @{status=$status}
        $after = Get-Observation
        if ($after.invocations -ne $before.invocations -or ($after.refs -join "`n") -ne ($baseline.refs -join "`n")) { throw 'Denied synthetic request started Git or changed refs.' }
        $restore = @{}
        foreach ($key in $case.Keys) { $restore[$key] = $true }
        Set-Policy $restore
        Invoke-Phase 'restored'
    }
    Set-Policy @{write=$false}
    Invoke-Phase 'read_only'
    Set-Policy @{write=$true}
    Invoke-Phase 'restored'
    if ($NativeMode) {
        Invoke-Phase 'native_pat_before'
        & $AuthorityControl @{revoke_native=$true}
        $before = Get-Observation
        Invoke-Phase 'native_pat_after'
        $after = Get-Observation
        if ($after.invocations -ne $before.invocations -or ($after.refs -join "`n") -ne ($baseline.refs -join "`n")) { throw 'Revoked native PAT started Git or changed refs.' }
        $native = (Invoke-GitCompose exec -T git-server python3 /opt/git-spike/control.py native-inspect | Out-String) | ConvertFrom-Json
        $actual = Get-Observation
        if ($native.operations -ne 2 -or !$native.allClosed -or !$actual.isolationPassed) { throw 'Native transport evidence is incomplete.' }
        & $AuthorityControl @{native_verify=$true;bytes=$actual.allocatedBytes;operations=$native.operations}
        Write-Output 'Signed admission HTTPS matrix passed with real SQL/native Git; quota backend is a controlled transport seam, not XFS.'
        return
    }
    $before = Get-Observation
    if ($AuthoritySetup) { & $AuthorityControl @{revoke_writer=$true} } else { Invoke-GitCompose exec -T git-server python3 /opt/git-spike/control.py revoke-writer | Out-Null }
    Invoke-Phase 'deny' @{status=401}
    $final = Get-Observation
    if ($final.invocations -ne $before.invocations -or $final.hookExecuted -or ($final.refs -join "`n") -ne ($baseline.refs -join "`n")) { throw 'Synthetic final refs/hook evidence disagrees.' }
    if ($AuthoritySetup) {
        & $AuthorityControl @{generation=$true}
        Invoke-Phase 'generation'
        $last = Get-Observation
        if ($last.invocations -ne $final.invocations -or ($last.refs -join "`n") -ne ($baseline.refs -join "`n")) { throw 'Core generation denial started Git or changed refs.' }
    }
    if ($AuthoritySetup) {
        Write-Output 'Real HTTPS Git with persisted Forge PAT/grants and fresh Core authority passed; application Git and G2 remain gated.'
    } else {
        Write-Output 'Real isolated HTTPS clone/fetch/push and synthetic PAT/ref-policy checks passed; application Git and G2 remain gated.'
    }
} finally {
    # Standalone fixture project only; no ordinary application containers/volumes.
    Invoke-GitCompose down --volumes --remove-orphans | Out-Null
}
