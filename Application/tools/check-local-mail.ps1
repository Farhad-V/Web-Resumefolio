#requires -Version 7.4
[CmdletBinding()]
param([Parameter(Mandatory)][string]$DockerExecutable,[Parameter(Mandatory)][string]$ProjectName)
$ErrorActionPreference='Stop'
$projectRoot=Split-Path $PSScriptRoot -Parent
$repositoryRoot=Split-Path $projectRoot -Parent
$runs=@{}
foreach($entry in @(@('core',8025),@('forge',8026))){
    $service=$entry[0];$run=[guid]::NewGuid().ToString('N');$runs[$service]=$run
    & $DockerExecutable compose --project-directory $projectRoot --file (Join-Path $projectRoot 'compose.yaml') --project-name $ProjectName exec -T $service app-entrypoint php /usr/local/bin/local-mail-smoke.php $run
    if($LASTEXITCODE -ne 0){throw "Local SMTP probe failed: $service"}
}
foreach($entry in @(@('core',8025,'forge'),@('forge',8026,'core'))){
    $service=$entry[0];$port=$entry[1];$other=$entry[2]
    $messages=(Invoke-RestMethod "http://127.0.0.1:$port/api/v1/messages?limit=100").messages
    $captured=@($messages | Where-Object { $_.Subject.Contains($runs[$service]) })
    if($captured.Count -ne 2){throw "Expected two captured messages for $service"}
    if(@($messages | Where-Object {$_.Subject.Contains($runs[$other])}).Count){throw 'A preview appeared in the other application inbox.'}
    foreach($kind in @('invitation','recovery')) {
        if(@($captured | Where-Object { $_.Subject -eq "Local $kind $($runs[$service])" }).Count -ne 1){throw 'Expected one preview for each message kind.'}
    }
    foreach($message in $captured){
        $detail=Invoke-RestMethod "http://127.0.0.1:$port/api/v1/message/$($message.ID)"
        if(-not $detail.Text.Contains($runs[$service]) -or @($detail.To).Count -ne 1 -or $detail.To[0].Address -ne 'capture@local.test'){throw 'Captured message content/recipient did not match the synthetic preview.'}
    }
    Write-Output "${service}: two SMTP previews captured with expected content; separate inbox verified."
}
