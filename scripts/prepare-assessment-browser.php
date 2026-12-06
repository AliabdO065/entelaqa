<?php

use App\Actions\ManageAssessments;
use App\Models\PlatformAdmin;
use App\Models\Tenant;

// All credential writes inherit the strict testing/prefixed disposable-MySQL guard.
require __DIR__.'/prepare-academic-browser.php';
$tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
$group = $tenant->groups()->where('name_en', 'Sample Group a')->firstOrFail();
$option = fn (string $ar, string $en, bool $correct) => ['label_ar' => $ar, 'label_en' => $en, 'is_correct' => $correct];
$actor = PlatformAdmin::where('name_en', 'Fictional Platform Administrator')->firstOrFail();
$exam = app(ManageAssessments::class)->run($actor, $tenant, 'store', [
    'title_ar' => 'اختبار متصفح تجريبي', 'title_en' => 'Browser assessment fixture',
    'instructions_ar' => 'راجع كل إجابة قبل التسليم.', 'instructions_en' => 'Review each answer before submitting.',
    'group_id' => $group->id, 'group_ids' => [$group->id], 'student_ids' => [], 'mode' => 'online',
    'maximum_mark' => '10.00', 'duration_minutes' => 30, 'allowed_attempts' => 2,
    'opens_at' => now()->subMinutes(10)->toIso8601String(), 'closes_at' => now()->addHours(3)->toIso8601String(),
    'questions' => [
        ['type' => 'mcq', 'prompt_ar' => 'ما وحدة القوة؟', 'prompt_en' => 'What is the unit of force?', 'maximum_mark' => '3.00', 'options' => [$option('نيوتن', 'Newton', true), $option('جول', 'Joule', false)]],
        ['type' => 'true_false', 'prompt_ar' => 'القوة كمية متجهة.', 'prompt_en' => 'Force is a vector.', 'maximum_mark' => '2.00', 'options' => [$option('صح', 'True', true), $option('خطأ', 'False', false)]],
        ['type' => 'short_answer', 'prompt_ar' => 'اشرح تأثير القوة.', 'prompt_en' => 'Explain the effect of force.', 'maximum_mark' => '5.00', 'options' => []],
    ],
]);
app(ManageAssessments::class)->run($actor, $tenant, 'publish', [], $exam);
echo "Prepared the fictional assigned exam in the disposable database.\n";
