$ErrorActionPreference = 'Stop'
Set-Location (Join-Path $PSScriptRoot '../..')
$env:DOCKER_CONFIG = "$env:USERPROFILE/.docker-h2o"
$env:DOCKER_HOST = 'npipe:////./pipe/dockerDesktopLinuxEngine'

docker run --rm `
    -v "${PWD}/storage/tls:/etc/letsencrypt" `
    -v 'C:/inetpub/wwwroot:/webroot' `
    certbot/certbot:v5.4.0 renew --quiet
if ($LASTEXITCODE -ne 0) { throw 'Certificate renewal failed.' }

docker compose --env-file .env.production -f compose.server.yaml exec -T web nginx -s reload
exit $LASTEXITCODE
