<?php

require __DIR__.'/../vendor/autoload.php';

use App\Models\PlatformAdmin;
use App\Models\Tenant;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || getenv('RUN_MYSQL_SCHEMA_TESTS') !== '1' || $app->configurationIsCached()
    || DB::connection()->getDriverName() !== 'mysql'
    || ! preg_match('/\Aothtas_schema_test_[a-z0-9_]+\z/', DB::connection()->getDatabaseName())) {
    throw new RuntimeException('Refusing username fixtures outside an explicitly selected disposable database.');
}
$password = getenv('AUTH_USERNAME_PASSWORD');
if (! is_string($password) || strlen($password) < 16 || strlen($password) > 72) {
    throw new RuntimeException('Provide a private disposable browser password.');
}
DB::transaction(function () use ($password): void {
    $tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
    $tenant->owner->forceFill(['username' => 'qa.teacher', 'password' => $password, 'must_change_password' => false])->save();
    $student = $tenant->studentProfiles()->whereSlug('learner-1')->firstOrFail();
    $student->user->forceFill(['username' => 'qa.student', 'password' => $password, 'must_change_password' => false])->save();
    PlatformAdmin::firstOrFail()->forceFill(['password' => $password, 'must_change_password' => false])->save();
});
echo "Prepared fictional username identities; no credentials printed.\n";
