<?php

namespace App\Actions;

use App\Enums\AccountStatus;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Owner-requested permanent student deletion (2026-12-26), replacing archive for students.
 *
 * Every educational and personal record of the student is removed. Payments already recorded stay in the
 * workspace ledger under a nameless tombstone so monthly income does not change; the tombstone also keeps the
 * student's link reserved so an old card or link can never open another student. Call inside the tenant-locked
 * transaction after authorization. Returns private file paths to remove once the transaction commits.
 */
final class PurgeStudent
{
    public function run(Tenant $tenant, StudentProfile $student, User $account): array
    {
        $t = $tenant->id;
        $own = fn (string $table) => DB::table($table)->where('tenant_id', $t)->where('student_profile_id', $student->id);
        $files = array_filter([$student->photo_path]);

        app(AccrueStudentFees::class)->stop($tenant, $student->id);
        foreach (['study_items', 'study_sessions', 'study_cards', 'study_notes', 'study_grades', 'study_days', 'learning_resource_students',
            'student_cards', 'community_poll_votes', 'community_challenge_submissions', 'community_responses'] as $table) {
            $own($table)->delete();
        }
        $files = [...$files, ...$own('student_reports')->pluck('path')->all()];
        $own('student_reports')->delete();

        $assignments = $own('task_assignments')->pluck('id');
        DB::table('task_assignment_changes')->where('tenant_id', $t)->whereIn('task_assignment_id', $assignments)->delete();
        DB::table('task_submissions')->where('tenant_id', $t)->whereIn('task_assignment_id', $assignments)->delete();
        $own('task_assignments')->delete();

        $attempts = $own('assessment_attempts')->pluck('id');
        $own('assessment_results')->delete();
        DB::table('attempt_answers')->where('tenant_id', $t)->whereIn('assessment_attempt_id', $attempts)->delete();
        $own('assessment_attempts')->delete();
        $own('assessment_recipients')->delete();

        $attendance = $own('attendance_records')->pluck('id');
        DB::table('attendance_changes')->where('tenant_id', $t)->whereIn('attendance_record_id', $attendance)->delete();
        $own('attendance_records')->delete();
        $own('session_roster_entries')->delete();
        $own('enrollments')->delete();
        DB::table('groups')->where('tenant_id', $t)->where('private_student_profile_id', $student->id)
            ->update(['private_student_profile_id' => null, 'status' => 'archived', 'deleted_at' => now()]);

        foreach (DB::table('portfolios')->where('tenant_id', $t)->where('user_id', $account->id)->get() as $portfolio) {
            $files[] = $portfolio->image_path;
            foreach ((array) json_decode((string) $portfolio->team, true) as $member) {
                $files[] = is_array($member) ? ($member['image_path'] ?? null) : null;
            }
            DB::table('portfolio_handles')->where('tenant_id', $t)->where('portfolio_id', $portfolio->id)->delete();
            DB::table('portfolios')->where('id', $portfolio->id)->delete();
        }

        $account->forceFill(['name_ar' => 'طالب محذوف', 'name_en' => 'Deleted student', 'mobile' => null, 'email' => null,
            'username' => 'deleted-'.$account->id, 'password' => Str::random(64), 'status' => AccountStatus::Archived,
            'must_change_password' => true, 'remember_token' => null, 'auth_version' => $account->auth_version + 1])->save();
        if (! $account->trashed()) {
            $account->delete();
        }
        $student->forceFill(['teacher_notes' => null, 'guardian_name' => null, 'guardian_mobile' => null, 'photo_path' => null,
            'biography' => null, 'reference' => null, 'purged_at' => now()])->save();
        if (! $student->trashed()) {
            $student->delete();
        }

        return array_values(array_filter($files));
    }
}
