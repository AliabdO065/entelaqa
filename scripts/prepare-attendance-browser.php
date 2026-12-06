<?php

use App\Models\ClassSession;
use App\Models\SessionRosterEntry;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

// Inherits the strict disposable-database guard and fictional identities.
require __DIR__.'/prepare-academic-browser.php';

DB::transaction(function (): void {
    $tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
    $group = $tenant->groups()->where('name_en', 'Sample Group a')->firstOrFail();
    $lesson = ClassSession::factory()->forTenant($tenant)->create([
        'group_id' => $group->id,
        'teacher_id' => $tenant->owner->id,
        'title_ar' => 'حصة اختبار الحضور',
        'title_en' => 'Browser attendance lesson',
        'starts_at' => now()->subMinutes(10),
        'ends_at' => now()->addMinutes(50),
        'status' => 'scheduled',
    ]);
    foreach ($group->enrollments()->whereNull('left_at')->get() as $enrollment) {
        SessionRosterEntry::factory()->forTenant($tenant)->create([
            'class_session_id' => $lesson->id,
            'student_profile_id' => $enrollment->student_profile_id,
        ]);
    }
});
echo "Prepared a current fictional attendance lesson in the disposable database.\n";
