<?php

/** Control only the explicitly provisioned, loopback-only local development server. */
$workspace = dirname(__DIR__);
$operation = $argv[1] ?? 'status';
if (! in_array($operation, ['status', 'stop'], true)) {
    fwrite(STDERR, "Usage: php scripts/local-mysql.php [status|stop]\n");
    exit(1);
}
try {
    $file = $workspace.'/.tools/local-setup/mysql-credentials.json';
    if (! is_file($file)) {
        throw new RuntimeException('Local MySQL credentials are missing.');
    }
    $credentials = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    $pdo = new PDO('mysql:host=127.0.0.1;port=3307;charset=utf8mb4', 'root', $credentials['root_password'], [PDO::ATTR_TIMEOUT => 2, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $identity = $pdo->query('SELECT VERSION() AS version, @@datadir AS data_directory, @@port AS port')->fetch(PDO::FETCH_ASSOC);
    $normalize = fn (string $path): string => strtolower(rtrim(str_replace('\\', '/', $path), '/'));
    $expected = realpath($workspace.'/.tools/mysql-local-data');
    if (! $expected || $normalize($identity['data_directory']) !== $normalize($expected)
        || (int) $identity['port'] !== 3307 || ! str_starts_with($identity['version'], '8.4.')) {
        throw new RuntimeException('Refusing an unrecognized database server.');
    }
    if ($operation === 'stop') {
        $pdo->exec('SHUTDOWN');
        fwrite(STDOUT, "Stopped this project's local MySQL server. Existing data is preserved.\n");
    } else {
        fwrite(STDOUT, 'Local MySQL '.$identity['version']." is ready on 127.0.0.1:3307.\n");
    }
} catch (Throwable $exception) {
    fwrite(STDERR, "The project's local MySQL server is unavailable or could not be verified. No changes were made.\n");
    exit(1);
}
