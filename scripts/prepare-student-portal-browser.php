<?php

use App\Actions\ManageTasks;
use App\Models\ClassSession;
use App\Models\PlatformAdmin;
use App\Models\SessionRosterEntry;
use App\Models\Tenant;

require __DIR__.'/prepare-academic-browser.php';
$tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
$student = $tenant->studentProfiles()->where('slug', 'learner-1')->firstOrFail();
$group = $tenant->groups()->where('name_en', 'Sample Group a')->firstOrFail();
$actor = PlatformAdmin::where('name_en', 'Fictional Platform Administrator')->firstOrFail();
$task = app(ManageTasks::class)->run($actor, $tenant, 'store', ['title_ar' => 'مراجعة فردية تجريبية', 'title_en' => 'Browser revision task',
    'description_ar' => 'حل ثلاثة أسئلة مع مراجعة خطوات الحل.', 'description_en' => 'Solve three questions and check the reasoning.',
    'instructions_ar' => 'حدّث تقدمك بعد كل خطوة.', 'instructions_en' => 'Update your progress after each step.',
    'priority' => 'high', 'due_at' => now()->addDay()->toIso8601String(), 'group_ids' => [], 'student_ids' => [$student->id]]);
app(ManageTasks::class)->run($actor, $tenant, 'publish', [], $task);
$lesson = ClassSession::factory()->forTenant($tenant)->create(['group_id' => $group->id, 'title_ar' => 'حصة مراجعة تجريبية', 'title_en' => 'Browser upcoming revision',
    'starts_at' => now()->addHours(2), 'ends_at' => now()->addHours(3), 'location' => 'Fictional room 2']);
SessionRosterEntry::factory()->forTenant($tenant)->create(['class_session_id' => $lesson->id, 'student_profile_id' => $student->id]);
foreach ($student->assessmentResults()->with('assessment')->get() as $result) {
    $result->forceFill(['published_at' => now()->subMinute()])->save();
    $result->assessment->forceFill(['results_published_at' => now()->subMinute()])->save();
}
echo "Prepared fictional dashboard and individual task fixtures in the guarded disposable database.\n";
