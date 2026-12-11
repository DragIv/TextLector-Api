$projectRoot = Split-Path $PSScriptRoot -Parent
$amqpDirectory = Join-Path $projectRoot 'var\runtime\php-amqp'
$env:PATH = $amqpDirectory + ';' + $env:PATH
$amqpExtension = Join-Path $amqpDirectory 'php_amqp.dll'
if (-not (Test-Path -LiteralPath $amqpExtension)) {
    throw 'Install the PHP AMQP extension into var/runtime/php-amqp first.'
}
& php.exe -d extension=pdo_pgsql -d extension=sodium -d extension=zip -d "extension=$amqpExtension" @args
exit $LASTEXITCODE
