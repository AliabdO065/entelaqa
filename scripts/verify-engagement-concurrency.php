<?php

require __DIR__.'/../vendor/autoload.php';

use App\Actions\ManageCommunity;
use App\Actions\ManageEngagement;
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
    throw new RuntimeException('Owned disposable MySQL required.');
}
$tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
app(TenantContext::class)->set($tenant);
if (($argv[1] ?? null) === 'worker') {
    $post = CommunityPost::forTenant($tenant)->findOrFail((int) $argv[2]);
    $student = $tenant->studentProfiles()->orderBy('id')->firstOrFail();
    try {
        app(ManageEngagement::class)->run($student->user, $post, $post->kind === 'poll' ? 'vote' : 'submit', $post->kind === 'poll'
            ? ['poll_option_id' => $post->pollOptions()->orderBy('position')->firstOrFail()->id, 'expected_revision' => 0]
            : ['answer_text' => 'Fictional answer '.$argv[3], 'confirmed' => true, 'expected_revision' => 0]);
        echo 'accepted';
    } catch (ValidationException) {
        echo 'rejected';
    }
    exit;
}
foreach (['poll', 'challenge'] as $kind) {
    $post = app(ManageCommunity::class)->run($tenant->owner, $tenant, 'store', ['kind' => $kind, 'status' => 'published', 'title_ar' => 'نشاط تزامن وهمي', 'title_en' => 'Fictional concurrency engagement', 'body_ar' => 'اختبار التزامن', 'body_en' => 'Concurrency test',
        'closes_at' => now()->addDays(2)->toIso8601ZuluString(), 'expected_revision' => 0, 'poll_options' => [['label_ar' => 'أ', 'label_en' => 'A'], ['label_ar' => 'ب', 'label_en' => 'B']]]);
    $workers = [];
    foreach ([1, 2] as $n) {
        $worker = new Process([PHP_BINARY, __FILE__, 'worker', (string) $post->id, (string) $n], dirname(__DIR__));
        $worker->setTimeout(30);
        $worker->start();
        $workers[] = $worker;
    }
    $accepted = 0;
    foreach ($workers as $worker) {
        $worker->wait();
        if (! $worker->isSuccessful()) {
            throw new RuntimeException('Concurrent worker failed.');
        }$accepted += (int) ($worker->getOutput() === 'accepted');
    }
    if ($kind === 'poll' && ($accepted !== 2 || $post->votes()->count() !== 1)) {
        throw new RuntimeException('Duplicate vote invariant failed.');
    }
    if ($kind === 'challenge' && ($accepted !== 1 || $post->submissions()->count() !== 1)) {
        throw new RuntimeException('Final answer invariant failed.');
    }
}
echo "Concurrent duplicate vote and competing final-answer checks passed.\n";
