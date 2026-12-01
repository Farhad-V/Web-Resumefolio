#requires -Version 7.4
[CmdletBinding()]
param(
 [Parameter(Mandatory)][ValidatePattern('^rf-local-[a-z0-9-]+$')][string]$ProjectName,
 [Parameter(Mandatory)][ValidatePattern('^[a-z_][a-z0-9_-]*@[a-zA-Z0-9.-]+$')][string]$SshTarget,
 [Parameter(Mandatory)][string]$IdentityFile,
 [ValidateRange(1,65535)][int]$Port=22,
 [switch]$CrashAfterClose,
 [ValidateSet('none','pre-ref','post-ref','hook-denied')][string]$RecoveryScenario='none',
 [switch]$DisposableXfsVerification
)
if (!$DisposableXfsVerification) { throw 'Explicitly opt in to disposable writes on the identified provisioned XFS volume.' }
if ($CrashAfterClose -and $RecoveryScenario -ne 'none') { throw 'Select exactly one process-loss scenario.' }
if ($env:DOCKER_HOST -or $env:DOCKER_CONTEXT) { throw 'Docker endpoint overrides are not supported.' }
$endpoint=docker context inspect --format '{{.Endpoints.docker.Host}}'
if ($LASTEXITCODE -ne 0 -or $endpoint -notmatch '^(npipe://|unix://)') { throw 'Only the local test Docker engine is permitted.' }
$ErrorActionPreference='Stop'
$root=Split-Path $PSScriptRoot -Parent
$context=@{run=[guid]::NewGuid().ToString();repositoryId=[guid]::NewGuid().ToString();epoch=[guid]::NewGuid().ToString();projectId=900061;recoveryScenario=$RecoveryScenario}
function Host-Phase($action,$data=@{}) {
 $values=@{}+$context+$data; $values['action']=$action
 $json=$values | ConvertTo-Json -Depth 14 -Compress
 $encodedInput=[Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($json))
 $program="import json,base64`nINPUT=json.loads(base64.b64decode('$encodedInput'))`n"+[IO.File]::ReadAllText((Join-Path $root 'docker/host-storage/host-verification-fixture.py'))
 $script="python3 - <<'PY'`n"+$program+"`nPY`n"
 $encodedScript=[Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes(($script -replace "`r",'')))
 # Ephemeral test key/ticket travel only through stdin, never argv or a local file.
 $output=$encodedScript | ssh -T -o BatchMode=yes -o StrictHostKeyChecking=yes -o ConnectTimeout=10 -o IdentitiesOnly=yes -p $Port -i $IdentityFile $SshTarget 'base64 --decode --ignore-garbage | sh'
 if ($LASTEXITCODE -eq 73 -and $action -eq 'execute-crash') { return @{crashObserved=$true} }
 if ($LASTEXITCODE -eq 74 -and $action -eq 'execute-post-ref') { return @{crashObserved=$true} }
 if ($LASTEXITCODE -ne 0) { throw "Native host fixture failed: $action" }
 return ($output -join "`n") | ConvertFrom-Json -AsHashtable
}
function Sql-Phase($action,$data=@{}) {
 $values=@{run=$context.run;action=$action}+$data
 $output=$values | ConvertTo-Json -Depth 12 -Compress | docker exec -i "${ProjectName}-forge-1" app-entrypoint native-broker-fixture
 if ($LASTEXITCODE -ne 0) { throw "Native SQL fixture failed: $action" }
 return ($output -join "`n") | ConvertFrom-Json -AsHashtable
}
$hostCreated=$false; $sqlAttempted=$false
try {
 $sources=@{}
 foreach ($name in @('quota_broker.py','launch_fence.py','native_gate.py','native_worker.py')) { $sources[$name]=[Convert]::ToBase64String([IO.File]::ReadAllBytes((Join-Path $root "docker/host-storage/$name"))) }
 $sources['pre-receive']=[Convert]::ToBase64String([IO.File]::ReadAllBytes((Join-Path $root 'docker/host-storage/hooks/pre-receive')))
 $sources['pre-receive.py']=[Convert]::ToBase64String([IO.File]::ReadAllBytes((Join-Path $root 'docker/host-storage/hooks/pre-receive.py')))
 $before=Host-Phase setup @{sources=$sources}; $hostCreated=$true
 if ($before.scenario -ne $RecoveryScenario) { throw "Host scenario mismatch: $($before.scenario)" }
 $sqlAttempted=$true
 $ticket=Sql-Phase setup @{repositoryId=$context.repositoryId;filesystemUuid=$before.filesystemUuid;epoch=$context.epoch;projectId=$context.projectId;beforeBytes=$before.beforeBytes;growthBytes=1048576}
 if ($RecoveryScenario -ne 'none') {
  $interrupted=Host-Phase "execute-$RecoveryScenario" @{key=$ticket.key;ticket=$ticket.ticket}
  if ($RecoveryScenario -eq 'post-ref') {
   if (!$interrupted.crashObserved) { throw 'Native post-ref process-loss barrier was not reached' }
   $interrupted=Host-Phase pending
  }
  $held=Sql-Phase hold @{receipt=$interrupted.receipt}
  if (!$held.reservationRetained) { throw 'Interrupted reservation was not retained' }
  $actual=Host-Phase reconcile
 } elseif ($CrashAfterClose) {
  $crash=Host-Phase execute-crash @{key=$ticket.key;ticket=$ticket.ticket}
  if (!$crash.crashObserved) { throw 'Broker process-loss barrier was not reached' }
  $actual=Host-Phase inspect
 } else {
  $actual=Host-Phase execute @{key=$ticket.key;ticket=$ticket.ticket}
 }
 $settled=Sql-Phase finish @{receipt=$actual.receipt;afterBytes=$actual.afterBytes}
 Write-Output "Real SQL-to-XFS broker passed: $($actual.nativeChecks) native checks; $($settled.checks) SQL checks; allocated bytes $($actual.afterBytes); native receipt settled exactly once; closed-loss: $CrashAfterClose; interrupted recovery: $RecoveryScenario; outcome: $($actual.recoveryOutcome)."
} finally {
 if ($hostCreated) { $cleaned=Host-Phase cleanup; if (!$cleaned.cleaned) { throw 'Native fixture cleanup unconfirmed' } }
 if ($sqlAttempted) { $cleaned=Sql-Phase cleanup; if (!$cleaned.cleaned) { throw 'SQL fixture cleanup unconfirmed' } }
}
