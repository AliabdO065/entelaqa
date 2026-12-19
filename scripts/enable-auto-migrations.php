<?php

/** One-time owner-authorized installer; does not deploy, connect to a DB or create backups. */

function automaticMigrationScript(string $source): string
{
    $marker = '# Entelaqa automatic migrations authorized 2026-12-19';
    $guard = '~^  if \[ ! -f "\$HOME/deploy/entelaqa-migrate-once" \]; then\n    echo "Database migrations changed\. Explicit approval is required\."\n    exit [0-9]+\n  fi\n  rm "\$HOME/deploy/entelaqa-migrate-once"\n~m';
    if (str_contains($source, $marker)) {
        if (substr_count($source, $marker) !== 1 || str_contains($source, 'entelaqa-migrate-once')) {
            throw new RuntimeException('Incomplete automatic migration setup.');
        }
        return $source;
    }
    if (substr_count($source, "migration_needed=0\n") !== 1 || preg_match_all($guard, $source) !== 1) {
        throw new RuntimeException('Dispatcher differs from the reviewed layout. No changes made.');
    }
    foreach (['  deploy-entelaqa) ;;', 'artisan migrate --force', 'migrations_started=1'] as $required) {
        if (substr_count($source, $required) !== 1) {
            throw new RuntimeException('Missing or ambiguous deployment control. No changes made.');
        }
    }
    $result = str_replace("migration_needed=0\n", $marker."\nmigration_needed=1\n", $source);
    $result = preg_replace($guard, "  # Owner-approved pending migrations run during release activation.\n", $result, 1);
    if ($result === null || str_contains($result, 'entelaqa-migrate-once')) {
        throw new RuntimeException('Unexpected additional approval guard. No changes made.');
    }
    return $result;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) {
    return;
}

$temporary = null;
$exitCode = 0;
try {
    $path = $argv[1] ?? getenv('HOME').'/deploy/entelaqa.sh';
    if (is_link($path) || !is_file($path) || !is_writable($path)) {
        throw new RuntimeException('Expected a writable regular deployment script.');
    }
    $before = stat($path);
    if (function_exists('posix_geteuid') && $before['uid'] !== posix_geteuid()) {
        throw new RuntimeException('Deployment script must belong to this user.');
    }
    $source = file_get_contents($path);
    if ($source === false) {
        throw new RuntimeException('Cannot read deployment script.');
    }
    $result = automaticMigrationScript($source);
    $temporary = tempnam(dirname($path), '.entelaqa-auto-');
    if ($temporary === false || file_put_contents($temporary, $result) !== strlen($result)) {
        throw new RuntimeException('Cannot stage deployment script.');
    }
    if (!chmod($temporary, $before['mode'] & 0777)) {
        throw new RuntimeException('Cannot preserve deployment script permissions.');
    }
    passthru('bash -n '.escapeshellarg($temporary), $status);
    if ($status !== 0) {
        throw new RuntimeException('Bash validation failed. Original script preserved.');
    }
    clearstatcache(true, $path);
    if (is_link($path) || fileinode($path) !== $before['ino'] || file_get_contents($path) !== $source) {
        throw new RuntimeException('Deployment script changed concurrently. Original preserved.');
    }
    if ($result !== $source && !rename($temporary, $path)) {
        throw new RuntimeException('Cannot atomically install deployment script.');
    }
    echo $result === $source ? "Automatic migrations already enabled.\n" : "Automatic migrations enabled.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'STOP: '.$error->getMessage()."\n");
    $exitCode = 1;
} finally {
    if (is_string($temporary) && is_file($temporary)) {
        unlink($temporary);
    }
}

exit($exitCode);
