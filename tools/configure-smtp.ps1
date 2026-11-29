#requires -Version 5.1
[CmdletBinding()]
param(
    [Parameter(Mandatory)][string]$Account,
    [string]$TestRecipient
)
$ErrorActionPreference='Stop'
$sender=[Net.Mail.MailAddress]::new($Account)
if($sender.Address -ne $Account -or $sender.Host -ne 'gmail.com'){throw 'Use the selected Gmail account address without a display name.'}
if(-not $TestRecipient){$TestRecipient=$Account}
$recipient=[Net.Mail.MailAddress]::new($TestRecipient)
if($recipient.Address -ne $TestRecipient){throw 'Use a plain test-recipient address.'}
$projectRoot=Split-Path $PSScriptRoot -Parent
$privateRoot=Join-Path $projectRoot '.local/smtp'
$passwordPath=Join-Path $privateRoot 'password'
$operatorPath=Join-Path $privateRoot 'operator.json'
& git -C $projectRoot check-ignore --quiet '.local/smtp/password'
if($LASTEXITCODE -ne 0){throw 'SMTP credential storage must be ignored by Git.'}
if((Test-Path $passwordPath) -or (Test-Path $operatorPath)){throw 'SMTP files already exist; refusing to overwrite retained credentials.'}
if([Environment]::OSVersion.Platform -ne [PlatformID]::Win32NT){throw 'This credential-entry helper targets the verified Windows environment.'}
$appPassword=Read-Host 'Gmail app password (hidden; not your account password)' -AsSecureString
try {
    $plainPassword=([Net.NetworkCredential]::new('', $appPassword).Password -replace '\s','')
    if($plainPassword -notmatch '^[A-Za-z0-9]{16}$'){throw 'Expected a 16-character Google app password; no value was stored.'}
    New-Item -ItemType Directory -Path $privateRoot -Force | Out-Null
    $acl=[Security.AccessControl.DirectorySecurity]::new()
    $acl.SetAccessRuleProtection($true,$false)
    $identity=[Security.Principal.WindowsIdentity]::GetCurrent().Name
    $acl.AddAccessRule([Security.AccessControl.FileSystemAccessRule]::new($identity,'FullControl','ContainerInherit,ObjectInherit','None','Allow'))
    Set-Acl -LiteralPath $privateRoot -AclObject $acl
    $operator=[ordered]@{host='smtp.gmail.com';port=465;scheme='smtps';account=$Account;test_recipient=$TestRecipient}
    [IO.File]::WriteAllText($passwordPath,$plainPassword,[Text.UTF8Encoding]::new($false))
    [IO.File]::WriteAllText($operatorPath,($operator | ConvertTo-Json),[Text.UTF8Encoding]::new($false))
    Write-Output 'SMTP input stored privately. No authentication or email was attempted; application wiring and verification remain pending.'
} finally {
    $plainPassword=$null
    $appPassword.Dispose()
}
