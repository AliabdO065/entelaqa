<?php

/** Create, migrate, seed, rollback, rebuild and test an owned disposable MySQL database. */
require __DIR__.'/../vendor/autoload.php';

use Database\Seeders\SampleDataSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;

$host = getenv('SCHEMA_TEST_HOST') ?: '127.0.0.1';
$port = getenv('SCHEMA_TEST_PORT') ?: '33070';
$user = getenv('SCHEMA_TEST_USER');
$password = getenv('SCHEMA_TEST_PASSWORD');
if (! $user || $password === false) {
    fwrite(STDERR, "Provide SCHEMA_TEST_USER and SCHEMA_TEST_PASSWORD for a disposable MySQL server. This command never uses application DB credentials.\n");
    exit(1);
}
$database = 'othtas_schema_test_'.gmdate('Ymd_His').'_'.bin2hex(random_bytes(3));
$server = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$created = false;
$exit = 1;
try {
    // No IF NOT EXISTS: a collision must never grant ownership of someone else's database.
    $server->exec("CREATE DATABASE `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $created = true;
    foreach (['APP_ENV' => 'testing', 'APP_KEY' => 'base64:MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3ODlhYmNkZWY=', 'DB_CONNECTION' => 'mysql', 'DB_URL' => '', 'DB_HOST' => $host, 'DB_PORT' => $port, 'DB_DATABASE' => $database, 'DB_USERNAME' => $user, 'DB_PASSWORD' => $password, 'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array', 'RUN_MYSQL_SCHEMA_TESTS' => '1'] as $key => $value) {
        putenv("$key=$value");
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }
    $app = require __DIR__.'/../bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    if ($app->configurationIsCached()) {
        throw new RuntimeException('Refusing cached application configuration. Clear it explicitly before verification.');
    }
    fwrite(STDOUT, 'MySQL '.DB::selectOne('SELECT VERSION() AS version')->version."; isolated database $database\n");
    foreach (['migrate', 'db:seed', 'migrate:rollback', 'migrate', 'db:seed'] as $index => $command) {
        $options = ['--force' => true];
        if ($command === 'db:seed') {
            $options['--class'] = SampleDataSeeder::class;
        }
        if ($command === 'migrate:rollback') {
            $options['--step'] = count(glob(__DIR__.'/../database/migrations/*.php'));
        }
        if (Artisan::call($command, $options) !== 0) {
            throw new RuntimeException("$command failed: ".Artisan::output());
        }
        fwrite(STDOUT, Artisan::output());
        if ($index === 1) {
            // Exercise an occupied-database upgrade, not just an empty-table migration.
            $snapshot = fn () => DB::table('users')->orderBy('id')->get()->map(fn ($row) => array_diff_key((array) $row, ['username' => true]))->all();
            $before = $snapshot();
            $migrationFiles = glob(__DIR__.'/../database/migrations/*.php');
            sort($migrationFiles);
            $names = array_map(fn ($file) => basename($file, '.php'), $migrationFiles);
            $usernameIndex = array_search('2026_11_10_000013_add_tenant_usernames', $names, true);
            if ($usernameIndex === false || DB::table('migrations')->orderByDesc('id')->value('migration') !== end($names)) {
                throw new RuntimeException('Unexpected migration head; refusing occupied username rollback.');
            }
            if (Artisan::call('migrate:rollback', ['--step' => count($names) - $usernameIndex, '--force' => true]) !== 0 || Schema::hasColumn('users', 'username')) {
                throw new RuntimeException('Username migration rollback verification failed.');
            }
            if (Artisan::call('migrate', ['--force' => true]) !== 0 || ! Schema::hasColumn('users', 'username') || $snapshot() !== $before) {
                throw new RuntimeException('Username upgrade changed existing account data.');
            }
            foreach (DB::table('users')->get(['id', 'role', 'username']) as $user) {
                if ($user->username !== ($user->role === 'owner' ? 'teacher-' : 'student-').$user->id) {
                    throw new RuntimeException('Username upgrade backfill verification failed.');
                }
            }
            fwrite(STDOUT, "Occupied-database username upgrade preserved all existing account fields and credentials.\n");
        }
        if ($index === 2 && Schema::hasTable('tenants')) {
            throw new RuntimeException('Rollback did not remove the domain tables.');
        }
    }
    $process = new Process([PHP_BINARY, __DIR__.'/../vendor/phpunit/phpunit/phpunit', '--testsuite=MySQL', '--colors=never'], dirname(__DIR__));
    $process->setTimeout(300);
    $exit = $process->run(fn (string $type, string $text) => fwrite($type === Process::ERR ? STDERR : STDOUT, $text));
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e).': '.$e->getMessage()."\n");
} finally {
    if ($created && preg_match('/\Aothtas_schema_test_[a-z0-9_]+\z/', $database)) {
        if (in_array('--keep', $argv, true)) {
            fwrite(STDOUT, "Kept disposable verification database: $database\n");
        } else {
            if (isset($app)) {
                DB::purge('mysql');
            }
            $server->exec("DROP DATABASE `$database`");
            fwrite(STDOUT, "Removed this run's disposable database.\n");
        }
    }
}
exit($exit);
