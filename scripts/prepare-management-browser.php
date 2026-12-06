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
    throw new RuntimeException('Refusing browser credentials outside an explicitly selected disposable database.');
}
$password = getenv('AUTH_MANAGEMENT_PASSWORD');
if (! is_string($password) || strlen($password) < 16 || strlen($password) > 72) {
    throw new RuntimeException('Provide a private disposable AUTH_MANAGEMENT_PASSWORD.');
}
DB::transaction(function () use ($password): void {
    $admin = PlatformAdmin::where('name_en', 'Fictional Platform Administrator')->where('mobile', '+9990000000001')->firstOrFail();
    $admin->forceFill(['password' => $password, 'must_change_password' => false])->save();
    $tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
    $tenant->owner->forceFill(['password' => $password, 'must_change_password' => false])->save();
});
echo "Prepared explicitly selected fictional browser identities; no secrets displayed.\n";
