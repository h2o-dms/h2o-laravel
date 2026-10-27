$ErrorActionPreference = 'Stop'
Set-Location (Join-Path $PSScriptRoot '../..')
$env:DOCKER_CONFIG = "$env:USERPROFILE/.docker-h2o"
$env:DOCKER_HOST = 'npipe:////./pipe/dockerDesktopLinuxEngine'

$deadline = (Get-Date).AddMinutes(3)
do {
    docker info --format '{{.OSType}}' *> $null
    if ($LASTEXITCODE -eq 0) { break }
    Start-Sleep -Seconds 5
} while ((Get-Date) -lt $deadline)

if ($LASTEXITCODE -ne 0) { throw 'Docker did not become available.' }
docker compose --env-file .env.production -f compose.server.yaml up -d
exit $LASTEXITCODE
