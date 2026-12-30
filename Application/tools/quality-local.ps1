#requires -Version 7.4
[CmdletBinding()]
param(
    [ValidateSet('Up','Start','Candidate','Rollback','Status','Seed','Load','Integrity','Snapshot','Restore','Down')][string]$Action = 'Status',
    [ValidatePattern('^[a-f0-9]{32}$')][string]$Run,
    [ValidateRange(1,120)][int]$WarmupSeconds = 120,
    [ValidateRange(1,900)][int]$MeasureSeconds = 900,
    [ValidatePattern('^[a-z][a-z0-9-]{0,40}$')][string]$Label='current',
    [ValidateSet('load','journey','administration')][string]$Fixture='load',
    [switch]$VerifiedCopies,
    [switch]$MailCapture,
    [ValidatePattern('^GH-[1-9][0-9]*(-[A-Za-z0-9]{1,32})?$')][string]$Review
)
$ErrorActionPreference = 'Stop'
$PSNativeCommandUseErrorActionPreference = $true
if($MailCapture -and $Action -ne 'Up'){throw 'MailCapture is selected only when creating a fresh quality run.'}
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
function Cidr-Range([string]$cidr) {
    $parts=$cidr.Split('/');$bytes=[Net.IPAddress]::Parse($parts[0]).GetAddressBytes()
    if($bytes.Length -ne 4){return $null}
    $value=[int64]0;foreach($byte in $bytes){$value=$value*256+$byte}
    $size=[int64][Math]::Pow(2,32-[int]$parts[1]);$first=[int64]([Math]::Floor($value/$size)*$size)
    return @{first=$first;last=$first+$size-1}
}
function Quality-Networks {
    $used=@(foreach($id in (docker network ls -q)) {
        $entries=(docker network inspect $id --format '{{json .IPAM.Config}}') | ConvertFrom-Json
        foreach($entry in $entries){if($entry.Subnet){$range=Cidr-Range $entry.Subnet;if($range){$range}}}
    })
    # Allocate only small fixture bridges; never prune networks or alter engine pools.
    $start=[Convert]::ToInt32($Run.Substring(0,4),16)%2048
    for($i=0;$i -lt 2048;$i++){
        $index=($start+$i)%2048;$third=[int][Math]::Floor($index/8);$fourth=($index%8)*32
        $block=Cidr-Range "10.253.$third.$fourth/27"
        if(@($used | Where-Object {$_.first -le $block.last -and $_.last -ge $block.first}).Count){continue}
        return @{quality=@{internal=$true;ipam=@{config=@(@{subnet="10.253.$third.$fourth/28"})}};web=@{ipam=@{config=@(@{subnet="10.253.$third.$($fourth+16)/28"})}}}
    }
    throw 'No unused quality fixture subnet is available.'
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
    if($MailCapture) {
        $services['core-mail']=@{
            image='axllent/mailpit:v1.34.0@sha256:23a2ef85bc50853ab3093645d1d64679afd8887e89da5e48a88940c172591a4e'
            user='1000:1000';networks=@('quality');read_only=$true;tmpfs=@('/tmp');cap_drop=@('ALL');security_opt=@('no-new-privileges:true')
            environment=@{MP_LABEL='isolated quality capture only';MP_DISABLE_VERSION_CHECK='true';MP_SMTP_DISABLE_RDNS='true';MP_SMTP_RELAY_ALL='false';MP_BLOCK_REMOTE_CSS_AND_FONTS='true';MP_ALLOWED_HOSTS='localhost,127.0.0.1,core-mail'}
        }
        $services.core.environment.MAIL_MAILER='smtp'
        $services.core.environment.MAIL_HOST='core-mail'
        $services.core.environment.MAIL_PORT='1025'
        $services.core.environment.MAIL_FROM_ADDRESS='core-no-reply@quality.invalid'
        $services.core.environment.MAIL_FROM_NAME='Core synthetic quality capture'
        $services.core.environment.QUALITY_MAIL_CAPTURE='true'
    }
    @{services=$services;networks=(Quality-Networks);volumes=$volumes;secrets=$secrets} | ConvertTo-Json -Depth 15 | Set-Content -LiteralPath $config
    Compose config --quiet
    Compose up -d --wait core-db forge-db
    if($MailCapture){Compose up -d core-mail}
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
    if($MailCapture) {
        $address=$ports.core.Substring(7)
        if($address -notmatch '^127\.0\.0\.1:[1-9][0-9]+$'){throw 'Mail capture requires an exact loopback Core URL.'}
        $definition=Get-Content -LiteralPath $config -Raw | ConvertFrom-Json -AsHashtable
        # Pin the already allocated loopback port before recreating Core so the
        # real email URL remains exact; never rewrite a delivered link in tests.
        $definition.services.core.ports=@("${address}:8000")
        $definition.services.core.environment.APP_URL=$ports.core
        $definition | ConvertTo-Json -Depth 15 | Set-Content -LiteralPath $config
        Compose up -d core
        if((Compose port core 8000).Trim() -cne $address){throw 'Mail capture Core URL changed.'}
    }
    @{run=$Run;project=$project;mailCapture=[bool]$MailCapture;mailImage=$(if($MailCapture){$services['core-mail'].image}else{$null});revision=(git -C $repository rev-parse HEAD).Trim();images=$images;urls=$ports;createdAt=[DateTime]::UtcNow.ToString('o')} | ConvertTo-Json -Depth 8 | Set-Content -LiteralPath $statePath
    Write-Output "Quality run ready: $Run (independent test databases and storage)."
    Write-Output "State: $statePath"
    return
}
if (!(Test-Path -LiteralPath $statePath)) { throw 'Quality run state is missing.' }
$state = Get-Content -LiteralPath $statePath -Raw | ConvertFrom-Json
if ($state.run -cne $Run -or $state.project -cne $project) { throw 'Quality run ownership mismatch.' }
if($state.PSObject.Properties['mailCapture'] -and $state.mailCapture -and $Action -in @('Snapshot','Restore')){throw 'Captured-mail recovery runs are not paired snapshot/restore fixtures.'}
if ($Action -in @('Start','Candidate','Rollback','Seed')) {
    $definition = Get-Content -LiteralPath $config -Raw | ConvertFrom-Json -AsHashtable
    if(!$definition.networks.ContainsKey('web')){$definition.networks.web = @{}}
    if (!$state.PSObject.Properties['baselineImages']) { $state | Add-Member -NotePropertyName baselineImages -NotePropertyValue ($state.images | ConvertTo-Json | ConvertFrom-Json) }
    if (!$state.PSObject.Properties['activeRevision']) { $state | Add-Member -NotePropertyName activeRevision -NotePropertyValue $state.revision }
    if ($Action -eq 'Candidate') {
        $nextImages=@{}
        foreach($app in @('core','forge')) { $nextImages[$app] = (docker image inspect "${project}-${app}-candidate:latest" --format '{{.Id}}').Trim() }
        if (!$state.PSObject.Properties['candidateRevision']) { $state | Add-Member -NotePropertyName candidateRevision -NotePropertyValue '' }
        if (!$state.candidateRevision -or ($state.PSObject.Properties['candidateImages'] -and ($state.candidateImages.core -cne $nextImages.core -or $state.candidateImages.forge -cne $nextImages.forge))) { $state.candidateRevision = (git -C $repository rev-parse HEAD).Trim() }
        if (!$state.PSObject.Properties['candidateImages']) { $state | Add-Member -NotePropertyName candidateImages -NotePropertyValue $nextImages } else { $state.candidateImages=$nextImages }
        $state.images=$nextImages
        $state.activeRevision=$state.candidateRevision
    }
    if ($Action -eq 'Rollback') { $state.images = $state.baselineImages | ConvertTo-Json | ConvertFrom-Json; $state.activeRevision=$state.revision }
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
            $seed = if($Fixture -eq 'journey'){'/quality/journey-seed.php'}elseif($Fixture -eq 'administration'){'/quality/admin-seed.php'}else{'/quality/seed.php'}
            $output = Compose exec -T $app app-entrypoint php $seed $app
            $manifest = ($output -join "`n") | ConvertFrom-Json
            if ($manifest.run -cne $Run) { throw 'Fixture run mismatch.' }
            $manifest | ConvertTo-Json -Depth 18 | Set-Content -LiteralPath (Join-Path $root "$app-fixture.json")
        }
        Write-Output 'Synthetic quality fixtures seeded; credentials retained only in the private run directory.'
    }
    'Load' {
        & node (Join-Path $PSScriptRoot 'browser-qa/quality-load.cjs') --state $statePath --warmup $WarmupSeconds --duration $MeasureSeconds
    }
    'Integrity' {
        foreach($app in @('core','forge')) {
            $output=Compose exec -T $app app-entrypoint php /quality/integrity.php $app
            $record=($output -join "`n") | ConvertFrom-Json
            if($record.run -cne $Run){throw 'Integrity run mismatch.'}
            $record | ConvertTo-Json -Depth 16 | Set-Content -LiteralPath (Join-Path $root "integrity-$Label-$app.json")
            Write-Output "Integrity $Label ${app}: $($record.fileCount) files; $($record.bytesValid) correct bytes; $($record.available) available."
        }
    }
    'Snapshot' {
        $snapshot = Join-Path $root "snapshot-$Label"
        Private-Directory $snapshot
        Compose stop core forge
        try {
            $snapshotId=[guid]::NewGuid().ToString()
            if($VerifiedCopies) {
                $proof=Compose run -T --rm --no-deps core app-entrypoint php /quality/copy-proof.php export $snapshotId
                $bundle=($proof -join "`n") | ConvertFrom-Json
                if($bundle.run -cne $Run -or $bundle.snapshot -cne $snapshotId){throw 'Source proof scope mismatch.'}
                [IO.File]::WriteAllText((Join-Path $snapshot 'copy-proof.json'),($proof -join "`n"))
            }
            foreach ($app in @('core','forge')) {
                $database = if ($app -eq 'core') { 'resumefolio_core_test' } else { 'projectforge_test' }
                Compose exec -T "$app-db" sh -c "export MYSQL_PWD=`$(cat /run/secrets/root_password); mysqldump -uroot --single-transaction --hex-blob --routines --triggers --set-gtid-purged=OFF $database > /tmp/quality.sql"
                $id = (Compose ps -q "$app-db").Trim()
                docker cp "${id}:/tmp/quality.sql" (Join-Path $snapshot "$app.sql")
                $id = (Compose ps -aq $app).Trim()
                docker cp "${id}:/app/storage/app" (Join-Path $snapshot "$app-storage")
            }
            Get-ChildItem -LiteralPath $snapshot -Recurse -File | ForEach-Object { @{path=[IO.Path]::GetRelativePath($snapshot,$_.FullName);sha256=(Get-FileHash -LiteralPath $_.FullName -Algorithm SHA256).Hash;bytes=$_.Length} } | ConvertTo-Json -Depth 4 | Set-Content -LiteralPath (Join-Path $root "snapshot-manifest-$Label.json")
            @{run=$Run;snapshot=$snapshotId;verifiedCopies=[bool]$VerifiedCopies;images=$state.images;revision=($state.activeRevision ?? $state.revision);capturedAt=[DateTime]::UtcNow.ToString('o')} | ConvertTo-Json -Depth 6 | Set-Content -LiteralPath (Join-Path $root "snapshot-metadata-$Label.json")
            Write-Output 'Quiesced paired SQL/private-file snapshot captured; source data retained.'
        } finally { Compose start core forge }
    }
    'Restore' {
        $snapshot=Join-Path $root "snapshot-$Label"
        $manifest=Get-Content -LiteralPath (Join-Path $root "snapshot-manifest-$Label.json") -Raw | ConvertFrom-Json
        $metadata=Get-Content -LiteralPath (Join-Path $root "snapshot-metadata-$Label.json") -Raw | ConvertFrom-Json
        if($metadata.run -cne $Run){throw 'Snapshot owner mismatch.'}
        if($VerifiedCopies -and (!$metadata.verifiedCopies -or !$Review)){throw 'Verified restoration requires source proofs and an explicit review reference.'}
        if($metadata.verifiedCopies -and !$VerifiedCopies){throw 'Explicitly opt into verified copy recovery for this snapshot.'}
        if($VerifiedCopies) {
            $proofPath=Join-Path $snapshot 'copy-proof.json'
            if(@($manifest | Where-Object path -eq 'copy-proof.json').Count -ne 1){throw 'The copy proof must be covered by the snapshot manifest.'}
            $bundle=Get-Content -LiteralPath $proofPath -Raw | ConvertFrom-Json
            if($bundle.run -cne $Run -or $bundle.snapshot -cne $metadata.snapshot){throw 'Copy proof snapshot mismatch.'}
        }
        foreach($item in $manifest) {
            $path=[IO.Path]::GetFullPath((Join-Path $snapshot $item.path))
            if(!$path.StartsWith([IO.Path]::GetFullPath($snapshot)+[IO.Path]::DirectorySeparatorChar,[StringComparison]::OrdinalIgnoreCase)){throw 'Invalid snapshot path.'}
            if((Get-FileHash -LiteralPath $path -Algorithm SHA256).Hash -cne $item.sha256){throw 'Snapshot digest mismatch.'}
        }
        $restoreProject="$project-restore"; $restoreConfig=Join-Path $root 'restore-compose.json'
        $existing=docker ps -aq --filter "label=com.docker.compose.project=$restoreProject"
        $existingVolumes=docker volume ls -q --filter "label=com.docker.compose.project=$restoreProject"
        if($existing -or $existingVolumes){throw 'Restored containers or retained volumes already exist; refusing to overwrite them.'}
        $definition=Get-Content -LiteralPath $config -Raw | ConvertFrom-Json -AsHashtable
        $definition.networks=Quality-Networks
        foreach($app in @('core','forge')) {
            if($metadata.images.$app -notmatch '^sha256:[a-f0-9]{64}$'){throw 'Invalid captured image identity.'}
            $definition.services[$app].image=$metadata.images.$app
            $definition.services[$app].environment.QUALITY_RESTORED='true'
            $definition.services[$app].environment.SESSION_COOKIE="quality_${app}_${Run}_restored"
        }
        $target=[guid]::NewGuid().ToString()
        if($VerifiedCopies) {
            $definition.services.core.environment.STORAGE_COPY_RECOVERY_ENABLED='true'
            $definition.services.core.environment.STORAGE_COPY_RECOVERY_TARGET=$target
        }
        $definition | ConvertTo-Json -Depth 15 | Set-Content -LiteralPath $restoreConfig
        $restoreArgs=@('compose','--project-name',$restoreProject,'--file',$restoreConfig)
        & docker @restoreArgs up -d --wait core-db forge-db
        & docker @restoreArgs create core forge
        foreach($app in @('core','forge')) {
            $database=if($app -eq 'core'){'resumefolio_core_test'}else{'projectforge_test'}
            $databaseId=(& docker @restoreArgs ps -q "$app-db").Trim()
            docker cp (Join-Path $snapshot "$app.sql") "${databaseId}:/tmp/quality.sql"
            & docker @restoreArgs exec -T "$app-db" sh -c "export MYSQL_PWD=`$(cat /run/secrets/root_password); mysql -uroot $database < /tmp/quality.sql"
            $id=(& docker @restoreArgs ps -aq $app).Trim()
            docker cp ((Join-Path $snapshot "$app-storage")+[IO.Path]::DirectorySeparatorChar+'.') "${id}:/app/storage/app/"
            # Only the newly allocated restored volume is affected; no source/live volume.
            $volume="${restoreProject}_${app}_storage"
            docker run --rm --network none --user 0 --cap-drop ALL --cap-add CHOWN --cap-add DAC_OVERRIDE --mount "type=volume,source=$volume,target=/storage" --entrypoint chown $metadata.images.$app -R 33:33 /storage/app
            $fence=& docker @restoreArgs run --rm --no-deps $app app-entrypoint php /quality/fence-restored.php $app
            $fence | Set-Content -LiteralPath (Join-Path $root "restored-fence-$app.json")
        }
        if($VerifiedCopies) {
            & docker @restoreArgs run -T --rm --no-deps core app-entrypoint php artisan down --no-interaction
            $receipt=Get-Content -LiteralPath $proofPath -Raw | & docker @restoreArgs run -T --rm --no-deps core app-entrypoint php /quality/copy-proof.php apply $target $Review
            $receipt | Set-Content -LiteralPath (Join-Path $root 'restored-copy-receipts.json')
            # Validate real protected reads before removing the maintenance fence or starting either HTTP app.
            $observation=& docker @restoreArgs run -T --rm --no-deps core app-entrypoint php /quality/integrity.php core
            $checked=($observation -join "`n") | ConvertFrom-Json
            if($checked.available -ne @($bundle.records).Count -or $checked.bytesValid -ne $checked.available){throw 'Recovered protected reads did not match proof coverage; target remains offline.'}
            $definition.services.core.environment.Remove('STORAGE_COPY_RECOVERY_ENABLED') | Out-Null
            $definition.services.core.environment.Remove('STORAGE_COPY_RECOVERY_TARGET') | Out-Null
            $definition | ConvertTo-Json -Depth 15 | Set-Content -LiteralPath $restoreConfig
            & docker @restoreArgs run -T --rm --no-deps core app-entrypoint php artisan up --no-interaction
        }
        & docker @restoreArgs up -d core forge
        $restored=$state | ConvertTo-Json -Depth 12 | ConvertFrom-Json
        $restored.project=$restoreProject
        $restored.images=$metadata.images
        $restored.activeRevision=$metadata.revision
        foreach($app in @('core','forge')){$restored.urls.$app='http://'+(& docker @restoreArgs port $app 8000).Trim()}
        $restored | ConvertTo-Json -Depth 12 | Set-Content -LiteralPath (Join-Path $root 'restored-state.json')
        foreach($app in @('core','forge')) {
            $record=& docker @restoreArgs exec -T $app app-entrypoint php /quality/integrity.php $app
            $record | Set-Content -LiteralPath (Join-Path $root "integrity-restored-$app.json")
        }
        Write-Output 'Independent restored stack created; SQL/file and availability observations recorded. Source retained.'
    }
    'Down' {
        $restoreConfig=Join-Path $root 'restore-compose.json'
        if(Test-Path -LiteralPath $restoreConfig) { docker compose --project-name "$project-restore" --file $restoreConfig down }
        Compose down
        Write-Output 'Only the named quality stacks stopped; test volumes and evidence retained.'
    }
}
