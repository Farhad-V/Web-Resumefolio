#requires -Version 7.4
[CmdletBinding()]
param([Parameter(Mandatory)][string]$DockerExecutable)
$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path $PSScriptRoot -Parent
$repositoryRoot = Split-Path $projectRoot -Parent
$localRoot = [IO.Path]::GetFullPath((Join-Path $repositoryRoot '.local'))
$scratchRoot = Join-Path $localRoot ('docker-context-check-' + [guid]::NewGuid().ToString('N'))
$contextRoot = Join-Path $scratchRoot 'context'
$outputRoot = Join-Path $scratchRoot 'output'
$excluded = @()
$included = @()
try {
    New-Item -ItemType Directory -Path $contextRoot -Force | Out-Null
    Copy-Item -LiteralPath (Join-Path $projectRoot '.dockerignore') -Destination (Join-Path $contextRoot '.dockerignore')
    foreach ($app in @('Core','ProjectForge')) {
        $base = "$app"
        $excluded += "$base/storage/app/private/direct.txt", "$base/storage/app/private/nested/private.txt", "$base/storage/app/public/upload.txt", "$base/storage/framework/testing/phpunit/results.txt"
        $included += "$base/public/index.php", "$base/storage/app/private/.gitignore", "$base/storage/app/public/.gitignore", "$base/storage/framework/testing/.gitignore"
    }
    foreach ($relative in @($excluded) + @($included)) {
        $path = Join-Path $contextRoot $relative
        New-Item -ItemType Directory -Path (Split-Path $path -Parent) -Force | Out-Null
        [IO.File]::WriteAllText($path,'synthetic Docker context fixture',[Text.UTF8Encoding]::new($false))
    }
    # Exercise BuildKit's real ignore rules using synthetic files only, never application data.
    "FROM scratch`nCOPY . /snapshot`n" | & $DockerExecutable build --progress=plain --file - --output "type=local,dest=$outputRoot" $contextRoot
    if ($LASTEXITCODE -ne 0) { throw 'Synthetic Docker context build failed.' }
    $leaked = @($excluded | Where-Object { Test-Path -LiteralPath (Join-Path $outputRoot "snapshot/$_") })
    if ($leaked.Count) { throw "Docker context includes $($leaked.Count) private/upload/test fixtures." }
    foreach ($relative in $included) {
        if (-not (Test-Path -LiteralPath (Join-Path $outputRoot "snapshot/$relative"))) { throw "Required source/scaffold file excluded: $relative" }
    }
    Write-Output 'Docker context passed: eight runtime fixtures excluded; eight source/scaffold fixtures retained.'
} finally {
    $resolvedScratch = [IO.Path]::GetFullPath($scratchRoot)
    $allowedPrefix = $localRoot + [IO.Path]::DirectorySeparatorChar
    if (-not $resolvedScratch.StartsWith($allowedPrefix,[StringComparison]::OrdinalIgnoreCase)) { throw 'Refusing cleanup outside the local scratch directory.' }
    if (Test-Path -LiteralPath $resolvedScratch) { Remove-Item -LiteralPath $resolvedScratch -Recurse -Force }
}
