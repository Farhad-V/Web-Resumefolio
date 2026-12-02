#requires -Version 7.4
[CmdletBinding()]
param(
 [Parameter(Mandatory)][ValidatePattern('^[a-z_][a-z0-9_-]*@[a-zA-Z0-9.-]+$')][string]$SshTarget,
 [Parameter(Mandatory)][string]$IdentityFile,
 [Parameter(Mandatory)][scriptblock]$SetupAuthority,
 [Parameter(Mandatory)][scriptblock]$AuthorityControl,
 [switch]$DisposableXfsVerification
)
$ErrorActionPreference='Stop'
if (!$DisposableXfsVerification) { throw 'Explicit disposable XFS scope required.' }
$root=Split-Path $PSScriptRoot -Parent
$context=@{run=[guid]::NewGuid().ToString();repositoryId='11111111-1111-4111-8111-111111111138';epoch=[guid]::NewGuid().ToString();projectId=900061;recoveryScenario='none';httpFixture=$true}
$sshArgs=@('-T','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','-o','ConnectTimeout=10','-o','IdentitiesOnly=yes','-i',$IdentityFile,$SshTarget)
function Host-Call($programFile,$action,$data=@{}) {
 $values=@{}+$context+$data; $values['action']=$action
 $input64=[Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes(($values | ConvertTo-Json -Depth 16 -Compress)))
 $program="import json,base64`nINPUT=json.loads(base64.b64decode('$input64'))`n"+[IO.File]::ReadAllText((Join-Path $root "docker/host-storage/$programFile"))
 $script="python3 - <<'PY'`n"+$program+"`nPY`n"
 $encoded=[Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes(($script -replace "`r",'')))
 $result=$encoded | ssh @sshArgs 'base64 --decode --ignore-garbage | sh'
 if ($LASTEXITCODE -ne 0) { throw "Attributed host HTTPS phase failed: $action" }
 return (($result -join "`n") | ConvertFrom-Json -AsHashtable)
}
function Client-Phase($phase,$data=@{}) {
 $payload=@{}+$data; $payload.phase=$phase
 $result=Host-Call 'host_http_fixture.py' 'client' @{payload=$payload}
 Write-Output "Host HTTPS phase $phase passed: $($result.checks) checks."
}
function Observe { return (Host-Call 'host_http_fixture.py' 'observe') }
$created=$false; $httpAttempted=$false; $tunnel=$null; $safe=$true
try {
 $sources=@{}
 foreach ($name in @('quota_broker.py','launch_fence.py','native_gate.py','native_worker.py','recovery_audit.py','projectforge-native.apparmor')) {
  $sources[$name]=[Convert]::ToBase64String([IO.File]::ReadAllBytes((Join-Path $root "docker/host-storage/$name")))
 }
 foreach ($name in @('pre-receive','pre-receive.py')) { $sources[$name]=[Convert]::ToBase64String([IO.File]::ReadAllBytes((Join-Path $root "docker/host-storage/hooks/$name"))) }
 $before=Host-Call 'host-verification-fixture.py' 'setup' @{sources=$sources}; $created=$true
 $setup=& $SetupAuthority @{filesystemUuid=$before.filesystemUuid;epoch=$context.epoch;projectId=900061}
 # Only this invocation owns the reverse forward. No credential values in argv.
 $start=[Diagnostics.ProcessStartInfo]::new((Get-Command ssh).Source)
 $start.UseShellExecute=$false; $start.CreateNoWindow=$true
 foreach ($arg in @('-N','-T','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','-o','ExitOnForwardFailure=yes','-o','ConnectTimeout=10','-o','IdentitiesOnly=yes','-o','ServerAliveInterval=10','-o','ServerAliveCountMax=2','-i',$IdentityFile,'-R','127.0.0.1:18481:127.0.0.1:18481',$SshTarget)) { $start.ArgumentList.Add($arg) }
 $tunnel=[Diagnostics.Process]::Start($start)
 Start-Sleep -Milliseconds 500
 if ($tunnel.HasExited) { throw 'Private authority tunnel could not start.' }
 $reachable=ssh @sshArgs 'curl --silent --fail --max-time 5 http://127.0.0.1:18481/up'
 if ($LASTEXITCODE -ne 0) { throw 'Private test authority is unreachable through the owned tunnel.' }
 $sources=@{}
 foreach ($name in @('server.py','client.py','askpass.py')) { $sources[$name]=[Convert]::ToBase64String([IO.File]::ReadAllBytes((Join-Path $root "docker/git-spike/$name"))) }
 $sources['host_http_adapter.py']=[Convert]::ToBase64String([IO.File]::ReadAllBytes((Join-Path $root 'docker/host-storage/host_http_adapter.py')))
 $httpAttempted=$true
 $tls=Host-Call 'host_http_fixture.py' 'setup' @{sources=$sources;nativeKey=$setup.nativeKey;ledgerSecret=$setup.ledgerSecret}
 Client-Phase 'allowed' @{tokens=$setup.tokens;certificate=$tls.certificate}
 $baseline=Observe
 foreach ($case in @(@{active=$false},@{entitled=$false},@{read=$false},@{available=$false})) {
  $prior=Observe
  & $AuthorityControl $case
  Client-Phase 'deny' @{status=$(if($case.ContainsKey('available')){503}else{403})}
  $after=Observe
  if ($after.invocations -ne $prior.invocations -or $after.ref -ne $baseline.ref) { throw 'Denied host request launched native work or changed refs.' }
  $restore=@{}; foreach($key in $case.Keys){$restore[$key]=$true}; & $AuthorityControl $restore
  Client-Phase 'restored'
 }
 & $AuthorityControl @{write=$false}; Client-Phase 'read_only'
 & $AuthorityControl @{write=$true}; Client-Phase 'restored'
 Client-Phase 'native_pat_before'; & $AuthorityControl @{revoke_native=$true}
 $prior=Observe; Client-Phase 'native_pat_after'; $after=Observe
 if ($after.invocations -ne $prior.invocations -or $after.ref -ne $baseline.ref) { throw 'Revoked PAT reached native work.' }
 if ($after.operations -ne 2 -or !$after.allClosed -or $after.hardBytes -ne $after.allocatedBytes) { throw 'Actual native journal/quota fence did not verify.' }
 Client-Phase 'host_quota_prepare'
 $prior=Observe
 Host-Call 'host_http_fixture.py' 'growth' @{bytes=1024} | Out-Null
 Client-Phase 'host_quota_denied'
 $denied=Observe
 if ($denied.operations -ne 3 -or $denied.allClosed -or $denied.ref -ne $prior.ref) { throw 'Kernel denial was not retained as uncertain.' }
 & $AuthorityControl @{native_uncertain=$true;beforeBytes=$prior.allocatedBytes}
 Client-Phase 'host_quota_blocked'
 $blocked=Observe
 if ($blocked.receives -ne $denied.receives -or $blocked.operations -ne 3) { throw 'Uncertain reservation admitted another native receive.' }
 $reconciled=Host-Call 'host_http_fixture.py' 'reconcile'
 & $AuthorityControl @{native_receipt=$true;receipt=$reconciled.receipt;bytes=$reconciled.allocatedBytes}
 Host-Call 'host_http_fixture.py' 'growth' @{bytes=4194304} | Out-Null
 Client-Phase 'host_quota_retry'
 $after=Observe
 if ($after.operations -ne 4 -or !$after.allClosed -or $after.hardBytes -ne $after.allocatedBytes) { throw 'Quota control did not close and freeze all operations.' }
 & $AuthorityControl @{native_verify=$true;bytes=$after.allocatedBytes;operations=$after.operations}
 Write-Output "Actual loopback Nginx/HTTPS -> Forge -> Broker/XFS passed: $($after.operations) closed operations; allocated/hard bytes $($after.allocatedBytes); native invocations $($after.invocations). RunId $($context.run)."
} finally {
 if ($httpAttempted) {
  try { $stopped=Host-Call 'host_http_fixture.py' 'stop'; if(!$stopped.stopped){throw 'Stop unconfirmed'} }
  catch { $safe=$false }
 }
 if ($safe -and $created) {
  try { $cleaned=Host-Call 'host-verification-fixture.py' 'cleanup'; if(!$cleaned.cleaned){throw 'Cleanup unconfirmed'} }
  catch { $safe=$false }
 }
 if ($tunnel -and !$tunnel.HasExited) { $tunnel.Kill(); $tunnel.WaitForExit() }
 if (!$safe) {
  $failure=[InvalidOperationException]::new("Retain attributed host fixture $($context.run); quiescence/cleanup unconfirmed.")
  $failure.Data['RetainHostFixture']=$true
  throw $failure
 }
}
