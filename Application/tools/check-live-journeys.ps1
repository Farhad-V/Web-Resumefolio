#requires -Version 7.4
[CmdletBinding()]
param(
    [Parameter(Mandatory)][ValidatePattern('^[a-f0-9]{40}$')][string]$SourceRevision,
    [ValidatePattern('^sha256:[a-f0-9]{64}$')][string]$CoreImage,
    [ValidatePattern('^sha256:[a-f0-9]{64}$')][string]$ForgeImage
)
$ErrorActionPreference='Stop'
$PSNativeCommandUseErrorActionPreference=$true
$repository=Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
$run=[guid]::NewGuid().ToString('N')
$root=Join-Path $repository ".local/quality-$run"
$helper=Join-Path $PSScriptRoot 'quality-local.ps1'
if([bool]$CoreImage -ne [bool]$ForgeImage){throw 'Supply both exact image IDs or neither.'}
try {
    & $helper Up -Run $run
    & $helper Seed -Run $run -Fixture journey
    $state=Get-Content (Join-Path $root 'state.json') -Raw | ConvertFrom-Json
    foreach($app in @('core','forge')) {
        # Up captures exact IDs from the existing local build; no normal tag/volume is changed.
        $image=if($CoreImage){if($app -eq 'core'){$CoreImage}else{$ForgeImage}}else{$state.images.$app}
        docker tag $image "rf-local-quality-${run}-${app}-candidate:latest"
    }
    & $helper Candidate -Run $run
    $state=Get-Content (Join-Path $root 'state.json') -Raw | ConvertFrom-Json
    $state.activeRevision=$SourceRevision; $state.candidateRevision=$SourceRevision
    $state | ConvertTo-Json -Depth 12 | Set-Content (Join-Path $root 'state.json')
    node (Join-Path $PSScriptRoot 'browser-qa/quality-live-journey.cjs') (Join-Path $root 'state.json')
    node (Join-Path $PSScriptRoot 'browser-qa/quality-live-pdf.cjs') (Join-Path $root 'state.json')
    $destination=Join-Path $repository '.local/live-verification-results'
    New-Item -ItemType Directory -Force $destination | Out-Null
    foreach($name in @('live-journey-result.json','live-pdf-result.json')) {
        Copy-Item -LiteralPath (Join-Path $root $name) -Destination (Join-Path $destination $name)
    }
    Write-Output 'Real Core browser/HTTP/database journey and PDF verification passed. Only redacted result JSON was copied.'
} finally {
    if(Test-Path (Join-Path $root 'state.json')) { & $helper Down -Run $run }
    elseif(Test-Path (Join-Path $root 'compose.json')) {
        docker compose --project-name "rf-local-quality-$run" --file (Join-Path $root 'compose.json') down
    }
}
