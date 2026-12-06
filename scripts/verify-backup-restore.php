<?php

/** Rehearse logical backup/restore using fictional verification data only. Never reads application DB config. */
require __DIR__.'/../vendor/autoload.php';

use Symfony\Component\Process\Process;

$source = getenv('SCHEMA_TEST_DATABASE');
$user = getenv('SCHEMA_TEST_USER');
$password = getenv('SCHEMA_TEST_PASSWORD');
$host = getenv('SCHEMA_TEST_HOST') ?: '127.0.0.1';
$port = getenv('SCHEMA_TEST_PORT') ?: '3307';
$dumpBinary = getenv('MYSQLDUMP_BINARY');
$mysqlBinary = getenv('MYSQL_BINARY');
if (! is_string($source) || ! preg_match('/\Aothtas_schema_test_[a-z0-9_]+\z/', $source) || ! $user || $password === false || ! is_file($dumpBinary ?: '') || ! is_file($mysqlBinary ?: '')) {
    throw new RuntimeException('Select a disposable source, verifier credentials and installed MySQL client binaries.');
}
$server = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$target = 'othtas_schema_test_restore_'.gmdate('Ymd_His').'_'.bin2hex(random_bytes(4));
$directory = dirname(__DIR__).'/.tools/restore-'.bin2hex(random_bytes(8));
if (! mkdir($directory, 0700)) {
    throw new RuntimeException('Cannot create private rehearsal directory.');
}
$options = $directory.'/client.cnf';
$dump = $directory.'/snapshot.sql';
$created = false;
$input = null;
try {
    $quote = fn ($v) => '"'.str_replace(['\\', '"', "\n", "\r"], ['\\\\', '\\"', '\\n', '\\r'], $v).'"';
    file_put_contents($options, "[client]\nhost=".$quote($host)."\nport=".(int) $port."\nuser=".$quote($user)."\npassword=".$quote($password)."\n");
    chmod($options, 0600);
    $tables = $server->query('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA='.$server->quote($source)." AND TABLE_TYPE='BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
    $counts = [];
    foreach ($tables as $table) {
        $counts[$table] = (int) $server->query("SELECT COUNT(*) FROM `$source`.`$table`")->fetchColumn();
    }
    $output = fopen($dump, 'xb');
    $process = new Process([$dumpBinary, '--defaults-extra-file='.$options, '--single-transaction', '--quick', '--no-tablespaces', '--set-gtid-purged=OFF', '--routines', '--triggers', '--events', $source]);
    $process->setTimeout(120);
    $process->run(function ($type, $text) use ($output): void {
        if ($type === Process::OUT) {
            fwrite($output, $text);
        }
    });
    fclose($output);
    if (! $process->isSuccessful()) {
        throw new RuntimeException('Logical dump failed; no source records changed.');
    }
    $server->exec("CREATE DATABASE `$target` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $created = true;
    $process = new Process([$mysqlBinary, '--defaults-extra-file='.$options, '--database='.$target]);
    $input = fopen($dump, 'rb');
    $process->setInput($input);
    $process->setTimeout(240);
    $process->run();
    fclose($input);
    if (! $process->isSuccessful()) {
        throw new RuntimeException('Restore rehearsal failed.');
    }
    foreach ($counts as $table => $count) {
        if ((int) $server->query("SELECT COUNT(*) FROM `$target`.`$table`")->fetchColumn() !== $count) {
            throw new RuntimeException('Restored row counts differ. Run the rehearsal without concurrent fixture writes.');
        }
    }
    foreach (['TABLE_CONSTRAINTS', 'REFERENTIAL_CONSTRAINTS'] as $view) {
        $count = fn ($db) => (int) $server->query("SELECT COUNT(*) FROM information_schema.$view WHERE CONSTRAINT_SCHEMA=".$server->quote($db))->fetchColumn();
        if ($count($source) !== $count($target)) {
            throw new RuntimeException('Restored integrity metadata differs.');
        }
    }
    echo 'PASS logical backup and isolated restore: '.count($counts).' tables, identical row counts and integrity-constraint counts. No application data used.'.PHP_EOL;
} finally {
    if (is_resource($input)) {
        fclose($input);
    }
    if ($created) {
        $server->exec("DROP DATABASE `$target`");
    }
    foreach ([$options, $dump] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    rmdir($directory);
}
