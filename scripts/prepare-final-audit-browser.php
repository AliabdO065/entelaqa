<?php

// The shared setup boots Laravel and refuses all non-testing/non-owned database targets.
require __DIR__.'/prepare-management-browser.php';

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

if (getenv('APP_KEY') !== 'base64:MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3ODlhYmNkZWY=') {
    throw new RuntimeException('Use the disposable verification APP_KEY from phpunit.xml for all audit processes.');
}
// Exercise only the new, index-only down/up in this owned database, not historical workflow migrations.
if (! in_array(DB::table('migrations')->orderByDesc('id')->value('migration'), ['2026_11_09_000012_index_platform_activity_feed', '2026_11_10_000013_add_tenant_usernames', '2026_11_17_000014_index_global_directory_identifiers'], true)) {
    throw new RuntimeException('Unexpected migration head; refusing rollback.');
}
foreach (['2026_11_09_000012_index_platform_activity_feed', '2026_11_17_000014_index_global_directory_identifiers'] as $name) {
    if (DB::table('migrations')->where('migration', $name)->exists()) {
        // Exercise only these known index changes, never roll back a later identity/workflow migration.
        $migration = require __DIR__.'/../database/migrations/'.$name.'.php';
        $migration->down();
        $migration->up();
    }
}
echo "New index migration down/up verified in the owned disposable database.\n";
foreach (['verify-assessment-concurrency.php', 'verify-task-concurrency.php', 'prepare-attendance-browser.php', 'prepare-assessment-browser.php', 'prepare-student-portal-browser.php', 'prepare-public-marketing-browser.php', 'prepare-auth-browser.php'] as $script) {
    $process = new Process([PHP_BINARY, __DIR__.'/'.$script], dirname(__DIR__));
    $process->setTimeout(90);
    $process->run();
    if (! $process->isSuccessful()) {
        // Never echo subprocess errors: fixtures may contain private temporary credentials.
        throw new RuntimeException('Audit fixture step failed: '.$script);
    }
    echo 'PASS '.$script."\n";
}
