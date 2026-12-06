<?php

require __DIR__.'/../vendor/autoload.php';
use App\Actions\ManageTasks;
use App\Models\PlatformAdmin;
use App\Models\Task;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Process\Process;

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || getenv('RUN_MYSQL_SCHEMA_TESTS') !== '1' || $app->configurationIsCached()
    || DB::connection()->getDriverName() !== 'mysql' || ! preg_match('/\Aothtas_schema_test_[a-z0-9_]+\z/', DB::connection()->getDatabaseName())) {
    throw new RuntimeException('Task concurrency fixtures require an explicitly selected disposable MySQL database.');
}
$tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
app(TenantContext::class)->set($tenant);
$student = $tenant->studentProfiles()->whereSlug('learner-1')->firstOrFail();
if (($argv[1] ?? '') === 'worker') {
    $task = Task::forTenant($tenant)->findOrFail((int) $argv[2]);
    $assignment = $task->assignments()->where('student_profile_id', $student->id)->firstOrFail();
    try {
        app(ManageTasks::class)->run($student->user, $tenant, 'progress', ['status' => $argv[3], 'expected_revision' => (int) $argv[4]], $task, $assignment);
        echo '200';
    } catch (HttpExceptionInterface $e) {
        if ($e->getStatusCode() !== 409) {
            throw $e;
        } echo '409';
    }
    exit;
}
$actor = PlatformAdmin::where('name_en', 'Fictional Platform Administrator')->firstOrFail();
$task = app(ManageTasks::class)->run($actor, $tenant, 'store', ['title_ar' => 'تحقق تزامن المهمة', 'title_en' => 'Task concurrency check',
    'description_ar' => 'مهمة تحقق تجريبية.', 'description_en' => 'A fictional verification task.', 'priority' => 'normal', 'group_ids' => [], 'student_ids' => [$student->id]]);
app(ManageTasks::class)->run($actor, $tenant, 'publish', [], $task);
$parallel = function (array $statuses, int $revision) use ($task): array {
    $processes = array_map(fn ($status) => new Process([PHP_BINARY, __FILE__, 'worker', (string) $task->id, $status, (string) $revision], dirname(__DIR__)), $statuses);
    foreach ($processes as $p) {
        $p->setTimeout(30);
        $p->start();
    }

    return array_map(function (Process $p) {
        $p->wait();
        if (! $p->isSuccessful()) {
            throw new RuntimeException($p->getErrorOutput().$p->getOutput());
        }

        return trim($p->getOutput());
    }, $processes);
};
$same = $parallel(['in_progress', 'in_progress'], 1);
sort($same);
if ($same !== ['200', '200']) {
    throw new RuntimeException('Identical progress retries failed.');
}
$competing = $parallel(['done', 'todo'], 2);
sort($competing);
$assignment = $task->assignments()->firstOrFail();
if ($competing !== ['200', '409'] || $assignment->progress_revision !== 3 || $assignment->changes()->count() !== 2) {
    throw new RuntimeException('Progress concurrency violated the revision/history invariant.');
}
echo "Parallel task progress passed: idempotent retries, one winning competing change and complete revision history.\n";
