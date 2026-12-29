$projectRoot = Split-Path $PSScriptRoot -Parent
$loadedExtensions = & php.exe -r 'echo implode(PHP_EOL, get_loaded_extensions());'
if ($LASTEXITCODE -ne 0) {
    exit $LASTEXITCODE
}

$phpOptions = @()
foreach ($extension in @('pdo_pgsql', 'sodium', 'zip')) {
    if ($extension -notin $loadedExtensions) {
        $phpOptions += '-d', "extension=$extension"
    }
}

$amqpDirectory = Join-Path $projectRoot 'var\runtime\php-amqp'
if ('amqp' -notin $loadedExtensions) {
    $amqpExtension = Join-Path $amqpDirectory 'php_amqp.dll'
    if (-not (Test-Path -LiteralPath $amqpExtension)) {
        throw 'Install the PHP AMQP extension into var/runtime/php-amqp first.'
    }
    $env:PATH = $amqpDirectory + ';' + $env:PATH
    $phpOptions += '-d', "extension=$amqpExtension"
}

& php.exe @phpOptions @args
exit $LASTEXITCODE
