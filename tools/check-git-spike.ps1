#requires -Version 7.4
[CmdletBinding()]
param([string]$DockerExecutable = 'docker', [Parameter(Mandatory)][ValidatePattern('^rf-local-[a-z0-9-]+$')][string]$ProjectName,
    [hashtable]$AuthoritySetup, [scriptblock]$AuthorityControl)
$ErrorActionPreference = 'Stop'
$root = Split-Path $PSScriptRoot -Parent
$compose = @('compose','--project-directory',$root,'--file',(Join-Path $root 'compose.git-spike.yaml'),'--project-name',"$ProjectName-git")
if ($AuthoritySetup) {
    if (!$AuthorityControl -or !$env:GIT_AUTHORITY_NETWORK) { throw 'Real authority fixture configuration missing.' }
    $compose += @('--file',(Join-Path $root 'compose.git-authority-spike.yaml'))
}
function Invoke-GitCompose {
    & $DockerExecutable @compose @args
    if ($LASTEXITCODE -ne 0) { throw 'Synthetic Git fixture operation failed.' }
}
function Set-Policy($Change) {
    if ($AuthoritySetup) { & $AuthorityControl $Change; return }
    $Change | ConvertTo-Json -Compress | & $DockerExecutable @compose exec -T git-server python3 /opt/git-spike/control.py state
    if ($LASTEXITCODE -ne 0) { throw 'Synthetic Git policy control failed.' }
}
function Get-Observation {
    $result = Invoke-GitCompose exec -T git-server python3 /opt/git-spike/control.py inspect
    return ($result -join "`n") | ConvertFrom-Json
}
function Invoke-Phase([string]$Phase, $Payload = @{}) {
    $Payload['phase'] = $Phase
    $result = $Payload | ConvertTo-Json -Depth 10 -Compress | & $DockerExecutable @compose exec -T git-client python3 /opt/git-spike/client.py
    if ($LASTEXITCODE -ne 0) { throw "Synthetic HTTPS Git phase failed: $Phase" }
    $summary = ($result -join "`n") | ConvertFrom-Json
    Write-Output "HTTPS Git phase $Phase passed: $($summary.checks) checks."
}
try {
    Invoke-GitCompose up --build -d --wait | Out-Null
    $setupJson = Invoke-GitCompose exec -T git-server python3 /opt/git-spike/control.py setup
    $setup = ($setupJson -join "`n") | ConvertFrom-Json -AsHashtable
    if ($AuthoritySetup) { $setup['tokens'] = $AuthoritySetup['tokens'] }
    Invoke-Phase 'allowed' $setup
    $baseline = Get-Observation
    if ($baseline.hookExecuted -or $baseline.refs.Count -ne 1) { throw 'Unexpected synthetic native ref or hook outcome.' }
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
    Invoke-GitCompose down --remove-orphans | Out-Null
}
