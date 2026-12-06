<?php

require __DIR__.'/../vendor/autoload.php';

use App\Actions\ManageAssessments;
use App\Actions\TakeAssessment;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\PlatformAdmin;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || getenv('RUN_MYSQL_SCHEMA_TESTS') !== '1' || $app->configurationIsCached()
    || DB::connection()->getDriverName() !== 'mysql' || ! preg_match('/\Aothtas_schema_test_[a-z0-9_]+\z/', DB::connection()->getDatabaseName())) {
    throw new RuntimeException('Concurrency fixtures require an explicitly selected disposable MySQL database.');
}
$tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
app(TenantContext::class)->set($tenant);
$student = $tenant->studentProfiles()->where('slug', 'learner-1')->firstOrFail()->user;
if (($argv[1] ?? null) === 'worker') {
    if (isset($argv[5])) {
        $student = $tenant->studentProfiles()->whereKey((int) $argv[5])->firstOrFail()->user;
    }
    $exam = Assessment::forTenant($tenant)->findOrFail((int) $argv[2]);
    $attempt = isset($argv[4]) && (int) $argv[4] > 0 ? AssessmentAttempt::forTenant($tenant)->findOrFail((int) $argv[4]) : null;
    $data = ['confirmed' => true, 'expected_revision' => 0, 'answers' => $exam->questions()->with('options')->get()->map(fn ($q) => ['question_id' => $q->id, 'question_option_id' => $q->options->firstWhere('is_correct', true)->id, 'answer_text' => null])->all()];
    if ($argv[3] === 'cycle') {
        $clock = microtime(true);
        $action = app(TakeAssessment::class);
        $start = $action->run($student, $exam, 'start', []);
        $attempt = AssessmentAttempt::forTenant($tenant)->findOrFail($start['id']);
        $saved = $action->run($student, $exam, 'save', $data, $attempt);
        $data['expected_revision'] = $saved['revision'];
        $action->run($student, $exam, 'submit', $data, $attempt);
        echo json_encode(['id' => $start['id'], 'milliseconds' => round((microtime(true) - $clock) * 1000)], JSON_THROW_ON_ERROR);
        exit;
    }
    echo json_encode(app(TakeAssessment::class)->run($student, $exam, $argv[3], $data, $attempt), JSON_THROW_ON_ERROR);
    exit;
}
$group = $tenant->groups()->where('name_en', 'Sample Group a')->firstOrFail();
$admin = PlatformAdmin::where('name_en', 'Fictional Platform Administrator')->firstOrFail();
$definition = ['title_ar' => 'تحقق التزامن', 'title_en' => 'Concurrency verification',
    'instructions_ar' => 'تحقق تجريبي.', 'instructions_en' => 'Fictional verification.', 'mode' => 'online', 'group_id' => $group->id,
    'group_ids' => [$group->id], 'student_ids' => [], 'maximum_mark' => '0.30', 'duration_minutes' => 30, 'allowed_attempts' => 2,
    'opens_at' => now()->subMinute()->toIso8601String(), 'closes_at' => now()->addHour()->toIso8601String(),
    'questions' => [['type' => 'true_false', 'prompt_ar' => 'صح أم خطأ', 'prompt_en' => 'True or false', 'maximum_mark' => '0.30',
        'options' => [['label_ar' => 'صح', 'label_en' => 'True', 'is_correct' => true], ['label_ar' => 'خطأ', 'label_en' => 'False', 'is_correct' => false]]]]];
$exam = app(ManageAssessments::class)->run($admin, $tenant, 'store', $definition);
app(ManageAssessments::class)->run($admin, $tenant, 'publish', [], $exam);
$parallel = function (string $operation, ?int $id = null) use ($exam): array {
    $args = [PHP_BINARY, __FILE__, 'worker', (string) $exam->id, $operation];
    if ($id) {
        $args[] = (string) $id;
    }
    $processes = [new Process($args, dirname(__DIR__)), new Process($args, dirname(__DIR__))];
    foreach ($processes as $process) {
        $process->setTimeout(30);
        $process->start();
    }

    return array_map(function (Process $p) {
        $p->wait();
        if (! $p->isSuccessful()) {
            throw new RuntimeException('Concurrent operation failed: '.$p->getErrorOutput().$p->getOutput());
        }

        return json_decode($p->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }, $processes);
};
$started = $parallel('start');
if ($started[0]['id'] !== $started[1]['id'] || $exam->attempts()->count() !== 1) {
    throw new RuntimeException('Concurrent starts created duplicate attempts.');
}
$parallel('submit', $started[0]['id']);
if ($exam->results()->count() !== 1 || $exam->results()->firstOrFail()->mark !== '0.30'
    || $exam->attempts()->firstOrFail()->answers()->count() !== 1) {
    throw new RuntimeException('Concurrent submission broke grading invariants.');
}
echo "Parallel start and submit passed: one attempt, one exact-decimal final result, no duplicate answers.\n";

// A different student's work must finish while the first student's row remains locked.
$profiles = $tenant->studentProfiles()->orderBy('id')->take(2)->get();
if ($profiles->count() !== 2) {
    throw new RuntimeException('Two fictional profiles are required.');
}
DB::beginTransaction();
try {
    Tenant::whereKey($tenant->id)->sharedLock()->firstOrFail();
    Assessment::whereKey($exam->id)->sharedLock()->firstOrFail();
    $tenant->studentProfiles()->whereKey($profiles[0]->id)->lockForUpdate()->firstOrFail();
    $worker = new Process([PHP_BINARY, __FILE__, 'worker', (string) $exam->id, 'start', '0', (string) $profiles[1]->id], dirname(__DIR__));
    $worker->setTimeout(10);
    $worker->run();
    if (! $worker->isSuccessful() || ! isset(json_decode($worker->getOutput(), true)['id'])) {
        throw new RuntimeException('An unrelated student was blocked by workspace/exam locking.');
    }
} finally {
    DB::rollBack();
}
echo "Independent student start passed while another student's row and shared workspace/exam locks remained held.\n";

config(['hashing.bcrypt.rounds' => 4]);
$loadStudents = StudentProfile::factory()->count(8)->forTenant($tenant)->create();
$definition['student_ids'] = $loadStudents->modelKeys();
$definition['group_ids'] = [];
$definition['allowed_attempts'] = 1;
$loadExam = app(ManageAssessments::class)->run($admin, $tenant, 'store', $definition);
app(ManageAssessments::class)->run($admin, $tenant, 'publish', [], $loadExam);
$workers = [];
$clock = microtime(true);
foreach ($loadStudents as $profile) {
    $process = new Process([PHP_BINARY, __FILE__, 'worker', (string) $loadExam->id, 'cycle', '0', (string) $profile->id], dirname(__DIR__));
    $process->setTimeout(45);
    $process->start();
    $workers[] = $process;
}
$times = [];
foreach ($workers as $process) {
    $process->wait();
    if (! $process->isSuccessful()) {
        throw new RuntimeException('Concurrent eight-student cycle failed; inspect the disposable test runtime.');
    }
    $times[] = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR)['milliseconds'];
}
if ($loadExam->attempts()->count() !== 8 || $loadExam->results()->where('mark', '0.30')->count() !== 8
    || $loadExam->attempts()->where('status', 'in_progress')->exists()) {
    throw new RuntimeException('Load probe violated attempt/result invariants.');
}
sort($times);
echo 'Eight concurrent domain start/save/submit cycles passed; wall seconds: '.round(microtime(true) - $clock, 2).'; median cycle ms: '.$times[3].'; slowest cycle ms: '.$times[7].". Not an HTTP/production capacity benchmark.\n";
