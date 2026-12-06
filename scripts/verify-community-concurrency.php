<?php

require __DIR__.'/../vendor/autoload.php';

use App\Actions\ManageCommunity;
use App\Models\CommunityPost;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || getenv('RUN_MYSQL_SCHEMA_TESTS') !== '1' || $app->configurationIsCached()
    || DB::connection()->getDriverName() !== 'mysql' || ! preg_match('/\Aothtas_schema_test_[a-z0-9_]+\z/', DB::connection()->getDatabaseName())) {
    throw new RuntimeException('An explicitly selected disposable MySQL testing database is required.');
}
$tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
app(TenantContext::class)->set($tenant);
$action = app(ManageCommunity::class);
if (($argv[1] ?? null) === 'worker') {
    $post = CommunityPost::forTenant($tenant)->findOrFail((int) $argv[2]);
    $student = $tenant->studentProfiles()->findOrFail((int) $argv[3]);
    try {
        $action->run($student->user, $tenant, 'respond', ['status' => 'going', 'expected_revision' => 0], $post);
        echo json_encode(['accepted' => true]);
    } catch (ValidationException) {
        echo json_encode(['accepted' => false]);
    }
    exit;
}
$post = $action->run($tenant->owner, $tenant, 'store', ['kind' => 'activity', 'status' => 'published', 'title_ar' => 'نشاط تجريبي للتزامن', 'title_en' => 'Fictional concurrency activity',
    'body_ar' => 'دعوة تجريبية.', 'body_en' => 'Fictional invitation.', 'starts_at' => now()->addDay()->toIso8601ZuluString(), 'capacity' => 1, 'expected_revision' => 0]);
$students = $tenant->studentProfiles()->orderBy('id')->take(2)->get();
if ($students->count() !== 2) {
    throw new RuntimeException('Two fictional students required.');
}
$processes = [];
foreach ($students as $student) {
    $worker = new Process([PHP_BINARY, __FILE__, 'worker', (string) $post->id, (string) $student->id], dirname(__DIR__));
    $worker->setTimeout(20);
    $worker->start();
    $processes[] = $worker;
}
$accepted = 0;
foreach ($processes as $worker) {
    $worker->wait();
    if (! $worker->isSuccessful()) {
        throw new RuntimeException('Concurrent RSVP failed; inspect the disposable test runtime.');
    }
    $accepted += (int) json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR)['accepted'];
}
if ($accepted !== 1 || $post->responses()->count() !== 1 || $post->responses()->reserved()->count() !== 1) {
    throw new RuntimeException('Activity capacity was exceeded.');
}
echo "Concurrent last-place RSVP passed: exactly one accepted student and one response, no overselling.\n";
