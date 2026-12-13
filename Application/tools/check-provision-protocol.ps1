#requires -Version 7.4
[CmdletBinding()]
param([string]$DockerExecutable='docker',[Parameter(Mandatory)][ValidatePattern('^rf-local-[a-z0-9-]+$')][string]$ProjectName)
$ErrorActionPreference='Stop'
$root=Split-Path $PSScriptRoot -Parent
$repositoryRoot=Split-Path $root -Parent
$run=[Guid]::NewGuid().ToString('N')
$container="$ProjectName-forge-1"
$directory="/tmp/i20-protocol-$run"
$localReceipt=Join-Path $repositoryRoot ".local/i20-receipt-$run.json"
$finished=$false
function Wait-ProtocolFile([string]$Name) {
    for($i=0;$i -lt 100;$i++) {
        & $DockerExecutable exec $container test -f "$directory/$Name"
        if($LASTEXITCODE -eq 0) { return }
        Start-Sleep -Milliseconds 100
    }
    throw "Protocol fixture did not produce $Name. It rolls back after its bounded deadline."
}
try {
    & $DockerExecutable exec --detach --env APP_ENV=testing $container php /app/tests/Support/provision-bridge.php $run
    if($LASTEXITCODE -ne 0) { throw 'Could not start rollback-scoped PHP fixture.' }
    Wait-ProtocolFile 'request.json'
    $request=& $DockerExecutable exec $container cat "$directory/request.json"
    if($LASTEXITCODE -ne 0) { throw 'Could not read synthetic PHP ticket.' }
    $source=(Resolve-Path (Join-Path $root 'docker/git-provisioner')).Path
    $hostSource=(Resolve-Path (Join-Path $root 'docker/host-storage')).Path
    $receipt=$request | & $DockerExecutable run --rm -i --network none --read-only --tmpfs /tmp:uid=10003,gid=10003,mode=0700,size=64m --user 10003:10003 --mount "type=bind,source=$source,target=/opt/git-provisioner,readonly" --mount "type=bind,source=$hostSource,target=/opt/host-storage,readonly" --entrypoint python3 "$ProjectName-git-git-worker" /opt/git-provisioner/tests/bridge_fixture.py
    if($LASTEXITCODE -ne 0) { throw 'Python coordinator rejected the PHP ticket.' }
    [IO.File]::WriteAllText($localReceipt,($receipt -join "`n"),[Text.UTF8Encoding]::new($false))
    & $DockerExecutable cp $localReceipt "${container}:$directory/receipt.json"
    if($LASTEXITCODE -ne 0) { throw 'Could not return synthetic Python receipt.' }
    Wait-ProtocolFile 'result.json'
    $result=& $DockerExecutable exec $container cat "$directory/result.json"
    if($LASTEXITCODE -ne 0) { throw 'Could not read protocol result.' }
    $finished=$true
    $summary=($result -join "`n") | ConvertFrom-Json
    if($summary.ok -ne $true) { throw "Cross-language fixture failed: $($summary.errorType)" }
    Write-Output "Provisioning PHP/Python protocol passed: $($summary.checks) checks; SQL fixture rolled back. Kernel quota and authority are simulated."
} finally {
    if($finished) {
        & $DockerExecutable exec --env APP_ENV=testing $container php /app/tests/Support/provision-bridge.php $run cleanup
        if($LASTEXITCODE -ne 0) { throw 'Protocol temporary-file cleanup failed.' }
    }
    if(Test-Path -LiteralPath $localReceipt) { Remove-Item -LiteralPath $localReceipt -Force }
}