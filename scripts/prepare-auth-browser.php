<?php

/** Optional Playwright fixture setup: only an explicitly selected disposable database. */
require __DIR__.'/../vendor/autoload.php';

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || getenv('RUN_MYSQL_SCHEMA_TESTS') !== '1'
    || ! preg_match('/\Aothtas_schema_test_[a-z0-9_]+\z/', DB::connection()->getDatabaseName())
    || DB::connection()->getDriverName() !== 'mysql' || $app->configurationIsCached()) {
    throw new RuntimeException('Refusing browser fixtures outside the explicitly selected disposable MySQL test database.');
}
$password = getenv('AUTH_BROWSER_PASSWORD');
if (! is_string($password) || strlen($password) < 16 || strlen($password) > 72 || str_contains($password, "\0")) {
    throw new RuntimeException('Provide a private AUTH_BROWSER_PASSWORD of 16–72 bytes for disposable browser fixtures.');
}
DB::transaction(function () use ($password, $argv): void {
    $existing = Tenant::withTrashed()->where('slug', 'physics-studio')->first();
    if ($existing) {
        if (! in_array('--reset-browser-password', $argv, true) || $existing->trashed()
            || $existing->name_en !== 'Browser Test Studio' || $existing->users()->count() !== 1
            || $existing->studentProfiles()->exists()) {
            throw new RuntimeException('Browser tenant already exists; refusing to overwrite existing work.');
        }
        $owner = $existing->users()->where('role', 'owner')->where('mobile', '+201012345678')->firstOrFail();
        $owner->forceFill(['password' => $password, 'must_change_password' => true, 'auth_version' => $owner->auth_version + 1])->save();

        return;
    }
    $tenant = Tenant::factory()->create(['slug' => 'physics-studio', 'name_ar' => 'مساحة اختبار المتصفح', 'name_en' => 'Browser Test Studio', 'published_at' => now()]);
    User::factory()->forTenant($tenant)->owner()->create(['mobile' => '+201012345678', 'password' => $password, 'must_change_password' => true]);
});
echo "Prepared an isolated browser fixture without displaying its password.\n";
