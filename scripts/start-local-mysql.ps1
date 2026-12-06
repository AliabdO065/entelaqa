$ErrorActionPreference = 'Stop'
$workspacePath = Split-Path -Parent $PSScriptRoot
$mysqlBase = Join-Path $workspacePath '.tools/mysql-runtime/mysql-8.4.13-winx64'
$mysqlData = Join-Path $workspacePath '.tools/mysql-local-data'
$phpExecutable = Join-Path $workspacePath '.tools/php/php.exe'
$controlScript = Join-Path $PSScriptRoot 'local-mysql.php'
if (!(Test-Path -LiteralPath (Join-Path $mysqlBase 'bin/mysqld.exe')) -or !(Test-Path -LiteralPath (Join-Path $mysqlData 'auto.cnf'))) {
    throw 'The local MySQL runtime/data directory has not been provisioned. This script never initializes or replaces data.'
}
$portClient = New-Object System.Net.Sockets.TcpClient
$portOpen = $false
try { $portClient.Connect('127.0.0.1', 3307); $portOpen = $true }
catch [System.Net.Sockets.SocketException] { }
finally { $portClient.Dispose() }
if ($portOpen) {
    & $phpExecutable $controlScript status
    if ($LASTEXITCODE -ne 0) { throw 'Port 3307 belongs to another or unverified server.' }
    exit 0
}
$serverArguments = @(
    '--no-defaults', ('"--basedir={0}"' -f $mysqlBase), ('"--datadir={0}"' -f $mysqlData),
    '--port=3307', '--bind-address=127.0.0.1', '--mysqlx=OFF', '--skip-log-bin',
    '--innodb-buffer-pool-size=128M', '--max-connections=50',
    ('"--log-error={0}"' -f (Join-Path $mysqlData 'local-server.err'))
)
Start-Process -FilePath (Join-Path $mysqlBase 'bin/mysqld.exe') -ArgumentList $serverArguments -WindowStyle Hidden
for ($probeAttempt = 0; $probeAttempt -lt 30; $probeAttempt++) {
    Start-Sleep -Milliseconds 1000
    $readyClient = New-Object System.Net.Sockets.TcpClient
    $readyPort = $false
    try { $readyClient.Connect('127.0.0.1', 3307); $readyPort = $true }
    catch [System.Net.Sockets.SocketException] { }
    finally { $readyClient.Dispose() }
    if ($readyPort) {
        & $phpExecutable $controlScript status
        if ($LASTEXITCODE -eq 0) { exit 0 }
        throw 'The listener on port 3307 could not be verified.'
    }
}
throw 'MySQL did not become ready. Inspect .tools/mysql-local-data/local-server.err.'
