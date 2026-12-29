#requires -Version 7.4
[CmdletBinding()]
param(
    [ValidateSet('Up','Start','Candidate','Rollback','Status','Seed','Load','Snapshot','Down')][string]$Action = 'Status',
    [ValidatePattern('^[a-f0-9]{32}$')][string]$Run,
    [ValidateRange(1,120)][int]$WarmupSeconds = 120,
    [ValidateRange(1,900)][int]$MeasureSeconds = 900
)
$ErrorActionPreference = 'Stop'
$PSNativeCommandUseErrorActionPreference = $true
$repository = Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
$application = Join-Path $repository 'Application'
if ($env:DOCKER_HOST -or $env:DOCKER_CONTEXT) { throw 'Quality checks require the local Docker context.' }
$endpoint = docker context inspect --format '{{.Endpoints.docker.Host}}'
if ($endpoint -notmatch '^(npipe://|unix://)') { throw 'Remote Docker engines are not allowed.' }
if (!$Run) {
    if ($Action -ne 'Up') { throw 'Supply the exact quality run ID.' }
    $Run = [guid]::NewGuid().ToString('N')
}
$root = Join-Path $repository ".local/quality-$Run"
$project = "rf-local-quality-$Run"
$config = Join-Path $root 'compose.json'
$statePath = Join-Path $root 'state.json'
function Compose {
    & docker compose --project-name $project --file $config @args
}
function Private-Directory($path) {
    New-Item -ItemType Directory -Path $path | Out-Null
    if ($IsWindows) {
        $acl = [Security.AccessControl.DirectorySecurity]::new()
        $acl.SetAccessRuleProtection($true,$false)
        $acl.AddAccessRule([Security.AccessControl.FileSystemAccessRule]::new([Security.Principal.WindowsIdentity]::GetCurrent().Name,'FullControl','ContainerInherit,ObjectInherit','None','Allow'))
        Set-Acl -LiteralPath $path -AclObject $acl
    } else { chmod 700 $path }
}
if ($Action -eq 'Up') {
    if (Test-Path -LiteralPath $root) { throw 'Refusing to overwrite an existing quality run.' }
    git -C $repository check-ignore --quiet ".local/quality-$Run/state.json"
    Private-Directory $root
    $normalHash = [Convert]::ToHexString([Security.Cryptography.SHA256]::HashData([Text.Encoding]::UTF8.GetBytes($repository.ToLowerInvariant()))).Substring(0,8).ToLowerInvariant()
    $services = @{}; $secrets = @{}; $volumes = @{}; $images = @{}
    foreach ($app in @('core','forge')) {
        $image = (docker image inspect "rf-local-$normalHash-${app}:latest" --format '{{.Id}}').Trim()
        $images[$app] = $image
        foreach ($kind in @('key','password','root')) {
            $name = "${app}_$kind"
            $value = if ($kind -eq 'key') { 'base64:' + [Convert]::ToBase64String([Security.Cryptography.RandomNumberGenerator]::GetBytes(32)) } else { [Convert]::ToHexString([Security.Cryptography.RandomNumberGenerator]::GetBytes(32)) }
            $path = Join-Path $root $name
            [IO.File]::WriteAllText($path,$value)
            if (!$IsWindows) { chmod 644 $path }
            $secrets[$name] = @{file=$path}
        }
        $db = if ($app -eq 'core') { 'resumefolio_core_test' } else { 'projectforge_test' }
        $username = if ($app -eq 'core') { 'rf_core_test' } else { 'rf_forge_test' }
        $volumes["${app}_database"] = @{}
        $volumes["${app}_storage"] = @{}
        $services["$app-db"] = @{
            image='mysql:8.4.13@sha256:8c233bad33d520a7aae1c1e619c3a9775f4a1ba2d463d692fada04ec7f40be00'
            environment=@{MYSQL_ROOT_PASSWORD_FILE='/run/secrets/root_password';MYSQL_DATABASE=$db;MYSQL_USER=$username;MYSQL_PASSWORD_FILE='/run/secrets/db_password'}
            secrets=@(@{source="${app}_root";target='root_password'},@{source="${app}_password";target='db_password'})
            volumes=@("${app}_database:/var/lib/mysql")
            command=@('--character-set-server=utf8mb4','--collation-server=utf8mb4_unicode_ci','--local-infile=0','--mysqlx=0')
            networks=@('quality')
            healthcheck=@{test=@('CMD-SHELL','MYSQL_PWD=$(cat /run/secrets/root_password) mysql --protocol=TCP -h127.0.0.1 -uroot --silent --execute="SELECT 1" >/dev/null');interval='2s';timeout='5s';retries=45;start_period='20s'}
        }
        $services[$app] = @{
            image=$image
            environment=@{APP_ENV='testing';APP_DEBUG='false';APP_URL='http://127.0.0.1';APP_LOCALE='en';DB_CONNECTION='mysql';DB_HOST="$app-db";DB_PORT='3306';DB_DATABASE=$db;DB_USERNAME=$username;SESSION_DRIVER='database';SESSION_ENCRYPT='true';SESSION_SECURE_COOKIE='false';SESSION_COOKIE="quality_${app}_$Run";CACHE_STORE='database';CACHE_PREFIX="quality_${app}_$Run";QUEUE_CONNECTION='database';MAIL_MAILER='array';LOG_CHANNEL='stderr';LOG_LEVEL='error';PHP_CLI_SERVER_WORKERS='5';IDENTITY_ENABLED='false';QUALITY_RUN=$Run}
            secrets=@(@{source="${app}_key";target='app_key'},@{source="${app}_password";target='db_password'})
            volumes=@("${app}_storage:/app/storage",@{type='bind';source=(Join-Path $PSScriptRoot 'quality');target='/quality';read_only=$true})
            ports=@('127.0.0.1::8000')
            networks=@('quality','web');cap_drop=@('ALL');security_opt=@('no-new-privileges:true');init=$true
            command=@('sh','-c','php /app/docker-target-guard.php test && export APP_ENV=local && cd /app/public && exec php -S 0.0.0.0:8000 /app/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')
        }
    }
    @{services=$services;networks=@{quality=@{internal=$true};web=@{}};volumes=$volumes;secrets=$secrets} | ConvertTo-Json -Depth 15 | Set-Content -LiteralPath $config
    Compose config --quiet
    Compose up -d --wait core-db forge-db
    foreach ($app in @('core','forge')) {
        # All migrations remain inside this guarded local Docker helper.
        Compose run --rm --no-deps $app sh -c 'php /app/docker-target-guard.php test && php artisan migrate --force --no-interaction'
    }
    Compose up -d core forge
    $ports=@{}
    foreach ($app in @('core','forge')) {
        $address = (Compose port $app 8000).Trim()
        $ports[$app] = "http://$address"
    }
    @{run=$Run;project=$project;revision=(git -C $repository rev-parse HEAD).Trim();images=$images;urls=$ports;createdAt=[DateTime]::UtcNow.ToString('o')} | ConvertTo-Json -Depth 8 | Set-Content -LiteralPath $statePath
    Write-Output "Quality run ready: $Run (independent test databases and storage)."
    Write-Output "State: $statePath"
    return
}
if (!(Test-Path -LiteralPath $statePath)) { throw 'Quality run state is missing.' }
$state = Get-Content -LiteralPath $statePath -Raw | ConvertFrom-Json
if ($state.run -cne $Run -or $state.project -cne $project) { throw 'Quality run ownership mismatch.' }
if ($Action -in @('Start','Candidate','Rollback','Seed')) {
    $definition = Get-Content -LiteralPath $config -Raw | ConvertFrom-Json -AsHashtable
    $definition.networks.web = @{}
    if (!$state.PSObject.Properties['baselineImages']) { $state | Add-Member baselineImages ($state.images | ConvertTo-Json | ConvertFrom-Json) }
    if ($Action -eq 'Candidate') {
        $state.images.core = (docker image inspect "${project}-core-candidate:latest" --format '{{.Id}}').Trim()
        if (!$state.PSObject.Properties['candidateRevision']) { $state | Add-Member candidateRevision '' }
        $state.candidateRevision = (git -C $repository rev-parse HEAD).Trim()
    }
    if ($Action -eq 'Rollback') { $state.images = $state.baselineImages | ConvertTo-Json | ConvertFrom-Json }
    foreach ($app in @('core','forge')) {
        if ($definition.services[$app].environment.QUALITY_RUN -cne $Run) { throw 'Fixture service scope mismatch.' }
        $definition.services[$app].networks = @('quality','web')
        $definition.services[$app].image = $state.images.$app
        $definition.services[$app].command = @('sh','-c','php /app/docker-target-guard.php test && export APP_ENV=local && cd /app/public && exec php -S 0.0.0.0:8000 /app/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')
    }
    $definition | ConvertTo-Json -Depth 15 | Set-Content -LiteralPath $config
    Compose up -d core forge
    foreach ($app in @('core','forge')) {
        $address = (Compose port $app 8000).Trim()
        if ($address -notmatch '^127\.0\.0\.1:[1-9][0-9]+$') { throw 'Quality HTTP port did not publish to loopback.' }
        $state.urls.$app = 'http://' + $address
    }
    $state | ConvertTo-Json -Depth 8 | Set-Content -LiteralPath $statePath
    if ($Action -in @('Start','Candidate','Rollback')) { Write-Output "Quality HTTP services started on isolated loopback ports ($Action)."; return }
}
switch ($Action) {
    'Status' { Compose ps }
    'Seed' {
        foreach ($app in @('core','forge')) {
            $output = Compose exec -T $app app-entrypoint php /quality/seed.php $app
            $manifest = ($output -join "`n") | ConvertFrom-Json
            if ($manifest.run -cne $Run) { throw 'Fixture run mismatch.' }
            $manifest | ConvertTo-Json -Depth 18 | Set-Content -LiteralPath (Join-Path $root "$app-fixture.json")
        }
        Write-Output 'Synthetic quality fixtures seeded; credentials retained only in the private run directory.'
    }
    'Load' {
        & node (Join-Path $PSScriptRoot 'browser-qa/quality-load.cjs') --state $statePath --warmup $WarmupSeconds --duration $MeasureSeconds
    }
    'Snapshot' {
        $snapshot = Join-Path $root 'snapshot'
        Private-Directory $snapshot
        Compose stop core forge
        try {
            foreach ($app in @('core','forge')) {
                $database = if ($app -eq 'core') { 'resumefolio_core_test' } else { 'projectforge_test' }
                Compose exec -T "$app-db" sh -c "export MYSQL_PWD=`$(cat /run/secrets/root_password); mysqldump -uroot --single-transaction --hex-blob --routines --triggers --set-gtid-purged=OFF $database > /tmp/quality.sql"
                $id = (Compose ps -q "$app-db").Trim()
                docker cp "${id}:/tmp/quality.sql" (Join-Path $snapshot "$app.sql")
                $id = (Compose ps -aq $app).Trim()
                docker cp "${id}:/app/storage/app" (Join-Path $snapshot "$app-storage")
            }
            Get-ChildItem -LiteralPath $snapshot -Recurse -File | ForEach-Object { @{path=[IO.Path]::GetRelativePath($snapshot,$_.FullName);sha256=(Get-FileHash -LiteralPath $_.FullName -Algorithm SHA256).Hash;bytes=$_.Length} } | ConvertTo-Json -Depth 4 | Set-Content -LiteralPath (Join-Path $root 'snapshot-manifest.json')
            Write-Output 'Quiesced paired SQL/private-file snapshot captured; source data retained.'
        } finally { Compose start core forge }
    }
    'Down' { Compose down; Write-Output 'Only the named quality stack stopped; test volumes and evidence retained.' }
}
