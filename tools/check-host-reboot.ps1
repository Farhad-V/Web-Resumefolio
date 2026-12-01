#requires -Version 7.4
[CmdletBinding()]
param(
 [Parameter(Mandatory)][ValidateSet('Prepare','Verify','Cleanup')][string]$Action,
 [Parameter(Mandatory)][ValidatePattern('^[a-z_][a-z0-9_-]*@[a-zA-Z0-9.-]+$')][string]$SshTarget,
 [Parameter(Mandatory)][string]$IdentityFile,
 [ValidateRange(1,65535)][int]$Port=22,
 [string]$RunId
)
$ErrorActionPreference='Stop'
if (!$RunId -and $Action -eq 'Prepare') { $RunId=[guid]::NewGuid().ToString() }
if (!$RunId -or [guid]::Parse($RunId).ToString() -cne $RunId) { throw 'An exact canonical probe RunId is required.' }
$root=Split-Path $PSScriptRoot -Parent
$revision=git -C $root rev-parse HEAD
if ($LASTEXITCODE -ne 0) { throw 'Source revision lookup failed.' }
$source=[IO.File]::ReadAllBytes((Join-Path $root 'docker/host-storage/reboot_probe.py'))
$sourceHash=[Convert]::ToHexString([Security.Cryptography.SHA256]::HashData($source)).ToLowerInvariant()
$inputValues=@{action=$Action.ToLowerInvariant();run=$RunId;revision=$revision;sourceSha256=$sourceHash}
$encodedInput=[Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes(($inputValues | ConvertTo-Json -Compress)))
$program="import json,base64`nINPUT=json.loads(base64.b64decode('$encodedInput'))`n"+[Text.Encoding]::UTF8.GetString($source)
$script="python3 - <<'PY'`n"+$program+"`nPY`n"
$encodedScript=[Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes(($script -replace "`r",'')))
$output=$encodedScript | ssh -T -o BatchMode=yes -o StrictHostKeyChecking=yes -o ConnectTimeout=10 -o IdentitiesOnly=yes -p $Port -i $IdentityFile $SshTarget 'base64 --decode --ignore-garbage | sh'
if ($LASTEXITCODE -ne 0 -and !($Action -eq 'Verify' -and $LASTEXITCODE -eq 2)) { throw 'Attributed reboot probe failed; inspect retained state before retrying.' }
$output
# This helper intentionally has no Reboot action. Downtime needs a separate
# explicit maintenance decision after the concrete preflight is reviewable.
