#requires -Version 7.4
[CmdletBinding()]
param(
 [Parameter(Mandatory)][ValidatePattern('^[a-z_][a-z0-9_-]*@[a-zA-Z0-9.-]+$')][string]$SshTarget,
 [Parameter(Mandatory)][string]$IdentityFile,
 [switch]$Baseline,
 [switch]$DisposableVerification
)
$ErrorActionPreference='Stop'
if (!$DisposableVerification) { throw 'Explicit disposable worker scope required.' }
$root=Split-Path $PSScriptRoot -Parent
$policy=[Convert]::ToBase64String([IO.File]::ReadAllBytes((Join-Path $root 'docker/host-storage/projectforge-native.apparmor')))
$program="PROFILE_SOURCE='$policy'`n"+[IO.File]::ReadAllText((Join-Path $root 'docker/host-storage/peer_isolation_probe.py'))
$encoded=[Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes(($program -replace "`r",'')))
$command=if($Baseline){'base64 --decode --ignore-garbage | python3 -'}else{'base64 --decode --ignore-garbage | python3 - --apparmor'}
$result=$encoded | ssh -T -o BatchMode=yes -o StrictHostKeyChecking=yes -o ConnectTimeout=10 -o IdentitiesOnly=yes -i $IdentityFile $SshTarget $command
if ($LASTEXITCODE -ne 0) { throw 'Peer isolation host check failed; inspect attributed state before rerunning.' }
$report=($result -join "`n") | ConvertFrom-Json
if (!$report.cleaned -or !$report.ownGitAllowed -or (!$Baseline -and !$report.passed) -or ($Baseline -and $report.passed)) { throw 'Peer isolation expected outcome not established.' }
$report | ConvertTo-Json -Depth 8
