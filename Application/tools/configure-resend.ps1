#requires -Version 5.1
[CmdletBinding()]
param(
    [ValidateSet('Configure','Status','Check','CheckFailureRetry')][string]$Action = 'Status',
    [string]$Recipient
)
$ErrorActionPreference = 'Stop'
if ($env:OS -ne 'Windows_NT') { throw 'This private profile uses Windows current-user encryption.' }
$projectRoot = Split-Path $PSScriptRoot -Parent
$repositoryRoot = Split-Path $projectRoot -Parent
$privateRoot = Join-Path $repositoryRoot '.local/resend-smtp'
$credentialPath = Join-Path $privateRoot 'credential.xml'
$settingsPath = Join-Path $privateRoot 'settings.json'
& git -C $repositoryRoot check-ignore --quiet '.local/resend-smtp/credential.xml'
if ($LASTEXITCODE -ne 0) { throw 'Private SMTP files must be ignored by Git.' }
if ($Action -eq 'Configure') {
    if ((Test-Path -LiteralPath $credentialPath) -or (Test-Path -LiteralPath $settingsPath)) {
        throw 'A profile already exists; refusing to overwrite retained credentials.'
    }
    if (Test-Path -LiteralPath $privateRoot) {
        if ((Get-Item -LiteralPath $privateRoot).Attributes -band [IO.FileAttributes]::ReparsePoint) {
            throw 'Private SMTP directory must not be a redirected path.'
        }
    } else { New-Item -ItemType Directory -Path $privateRoot | Out-Null }
    $identity = [Security.Principal.WindowsIdentity]::GetCurrent().Name
    $acl = New-Object Security.AccessControl.DirectorySecurity
    $acl.SetAccessRuleProtection($true,$false)
    $acl.AddAccessRule((New-Object Security.AccessControl.FileSystemAccessRule($identity,'FullControl','ContainerInherit,ObjectInherit','None','Allow')))
    Set-Acl -LiteralPath $privateRoot -AclObject $acl
    $secureKey = Read-Host 'Resend sending API key (hidden)' -AsSecureString
    $credential = New-Object Management.Automation.PSCredential('resend',$secureKey)
    try {
        $plainKey = $credential.GetNetworkCredential().Password
        if ($plainKey -notmatch '^re_\S+$') { throw 'Expected a Resend API key starting with re_; no credential was stored.' }
        $credential | Export-Clixml -LiteralPath $credentialPath
        $settings = [ordered]@{host='smtp.resend.com';port=465;scheme='smtps';username='resend';sender='notifications@resumefolio.de';name='Resumefolio'}
        [IO.File]::WriteAllText($settingsPath,($settings | ConvertTo-Json),[Text.UTF8Encoding]::new($false))
    } finally { $plainKey = $null; $credential = $null; if ($secureKey) { $secureKey.Dispose() } }
    Write-Output 'Private Resend profile saved with Windows current-user encryption. No email sent; local Mailpit settings unchanged.'
    return
}
if (-not (Test-Path -LiteralPath $credentialPath) -or -not (Test-Path -LiteralPath $settingsPath)) {
    if ($Action -eq 'Status') { Write-Output 'Resend profile not configured. Run -Action Configure.'; return }
    throw 'Run -Action Configure first.'
}
$settings = Get-Content -LiteralPath $settingsPath -Raw | ConvertFrom-Json
if ($settings.host -ne 'smtp.resend.com' -or $settings.port -ne 465 -or $settings.scheme -ne 'smtps' -or
    $settings.username -ne 'resend' -or $settings.sender -ne 'notifications@resumefolio.de' -or $settings.name -ne 'Resumefolio') {
    throw 'SMTP profile does not match the approved website sender.'
}
if ($Action -eq 'Status') {
    Write-Output 'Private profile present: Resumefolio <notifications@resumefolio.de>, SMTP over TLS on port 465. Delivery is not verified by Status.'
    return
}
try { $address = [Net.Mail.MailAddress]::new($Recipient) } catch { throw 'Check requires one authorized address via -Recipient.' }
if ($address.Address -ne $Recipient -or $Recipient -match '[\r\n]') { throw 'Recipient must be one plain email address.' }
if ($env:DOCKER_HOST -or $env:DOCKER_CONTEXT) { throw 'Unset Docker endpoint overrides before checking provider mail.' }
$dockerCommand = Get-Command docker -ErrorAction SilentlyContinue
$dockerExecutable = if ($dockerCommand) { $dockerCommand.Source } else { 'C:/Program Files/Docker/Docker/resources/bin/docker.exe' }
if (-not (Test-Path -LiteralPath $dockerExecutable)) { throw 'Local Docker is unavailable.' }
$endpoint = & $dockerExecutable context inspect --format '{{.Endpoints.docker.Host}}'
if ($LASTEXITCODE -ne 0 -or $endpoint -notmatch '^(npipe://|unix://)') { throw 'Only the local Docker engine is permitted.' }
$hash = [Security.Cryptography.SHA256]::Create()
try { $projectName = 'rf-local-' + ([BitConverter]::ToString($hash.ComputeHash([Text.Encoding]::UTF8.GetBytes($repositoryRoot.ToLowerInvariant())))).Replace('-','').Substring(0,8).ToLowerInvariant() } finally { $hash.Dispose() }
$composeArgs = @('compose','--project-directory',$projectRoot,'--file',(Join-Path $projectRoot 'compose.yaml'),'--project-name',$projectName)
$probePath = '/tmp/resumefolio-smtp-' + [guid]::NewGuid().ToString('N') + '.php'
$probeBytes = [IO.File]::ReadAllBytes((Join-Path $PSScriptRoot 'check-provider-mail.php'))
$writer = '<?php if (file_put_contents("' + $probePath + '", base64_decode("' + [Convert]::ToBase64String($probeBytes) + '")) === false) { exit(1); }'
$writer | & $dockerExecutable @composeArgs exec -T core php /dev/stdin
if ($LASTEXITCODE -ne 0) { throw 'Cannot prepare the local provider check.' }
try {
    $credential = Import-Clixml -LiteralPath $credentialPath
    if ($credential -isnot [Management.Automation.PSCredential] -or $credential.UserName -ne 'resend') { throw 'Invalid private credential record.' }
    $scenario = if ($Action -eq 'CheckFailureRetry') { 'retry' } else { 'delivery' }
    $payload = @{scenario=$scenario;key=$credential.GetNetworkCredential().Password;recipient=$Recipient;sender=$settings.sender;run=[guid]::NewGuid().ToString('N')} | ConvertTo-Json -Compress
    # The key travels over stdin, never the process command line or persistent container configuration.
    $payload | & $dockerExecutable @composeArgs exec -T core app-entrypoint php $probePath
    if ($LASTEXITCODE -ne 0) { throw 'Provider SMTP check incomplete. Reconcile provider records before retrying; diagnostics remain private.' }
} finally {
    $payload = $null; $credential = $null
    & $dockerExecutable @composeArgs exec -T core rm -- $probePath | Out-Null
}
