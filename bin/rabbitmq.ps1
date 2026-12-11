param(
    [ValidateSet('start', 'stop', 'status')]
    [string]$RabbitAction = 'start'
)

$projectRoot = Split-Path $PSScriptRoot -Parent
$env:ERLANG_HOME = Join-Path $projectRoot 'var\runtime\erlang'
$env:ERL_EPMD_ADDRESS = '127.0.0.1'
$rabbitRuntime = Get-ChildItem (Join-Path $projectRoot 'var\runtime\rabbitmq') -Directory -Filter 'rabbitmq_server-*' | Select-Object -First 1
if ($null -eq $rabbitRuntime) {
    throw 'Install RabbitMQ into var/runtime/rabbitmq first.'
}
$env:RABBITMQ_BASE = Join-Path $projectRoot 'var\rabbitmq'
$env:RABBITMQ_CONFIG_FILE = Join-Path $env:RABBITMQ_BASE 'rabbitmq'
$env:RABBITMQ_ENABLED_PLUGINS_FILE = Join-Path $env:RABBITMQ_BASE 'enabled_plugins'
$env:RABBITMQ_NODENAME = 'textlector@localhost'
$env:RABBITMQ_SERVER_ADDITIONAL_ERL_ARGS = '-kernel inet_dist_use_interface {127,0,0,1}'
$rabbitBin = Join-Path $rabbitRuntime.FullName 'sbin'

switch ($RabbitAction) {
    'start' { & (Join-Path $rabbitBin 'rabbitmq-server.bat') -detached }
    'stop' { & (Join-Path $rabbitBin 'rabbitmqctl.bat') stop }
    'status' { & (Join-Path $rabbitBin 'rabbitmq-diagnostics.bat') -q ping }
}
exit $LASTEXITCODE
