<?php

namespace App\Actions;

use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Group;
use App\Models\GroupSchedule;
use App\Models\StudentProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Call inside the tenant-locked transaction shared by every academic/student write. */
class ManageEnrollments
{
    public function replace(StudentProfile $student, array $ids): void
    {
        $current = $student->enrollments()->forTenant($student->tenant_id)->whereNull('left_at')->pluck('group_id')->all();
        foreach (array_diff($current, $ids) as $id) {
            $group = Group::withTrashed()->forTenant($student->tenant_id)->findOrFail($id);
            $this->set($group, $student, false);
        }
        foreach ($ids as $id) {
            $group = Group::forTenant($student->tenant_id)->where('status', 'active')->findOrFail($id);
            $this->set($group, $student, true);
        }
    }

    public function set(Group $group, StudentProfile $student, bool $join): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Enrollment writes require a tenant transaction.');
        }
        abort_unless($group->tenant_id === $student->tenant_id, 404);
        if ($join && $student->assigned_teacher_user_id !== null && (int) $group->teacher_id !== (int) $student->assigned_teacher_user_id) {
            $this->matchResponsibleTeacher($group, $student);
        }
        $record = Enrollment::forTenant($group->tenant_id)->where('group_id', $group->id)->where('student_profile_id', $student->id)->first();
        if ($join) {
            if ($group->trashed() || $group->status !== 'active' || $student->trashed()) {
                throw ValidationException::withMessages(['student_ids' => __('academic.inactive')]);
            }
            $occupied = $group->enrollments()->forTenant($group->tenant_id)->whereNull('left_at')->whereHas('studentProfile')->count();
            $already = $record && ! $record->left_at;
            if ($group->capacity && $occupied + ($already ? 0 : 1) > $group->capacity) {
                throw ValidationException::withMessages(['group_ids' => __('academic.capacity')]);
            }
            $this->conflicts($group, $student);
            $record ??= new Enrollment;
            $record->forceFill(['tenant_id' => $group->tenant_id, 'group_id' => $group->id, 'student_profile_id' => $student->id,
                'joined_at' => $record->joined_at ?? now(), 'left_at' => null])->save();
            if ($student->user->status->value === 'active') {
                $ids = ClassSession::forTenant($group->tenant_id)->where('group_id', $group->id)->where('status', 'scheduled')->where('starts_at', '>', now())->pluck('id');
                foreach ($ids->chunk(500) as $batch) {
                    $rows = $batch->map(fn ($id) => ['tenant_id' => $group->tenant_id, 'class_session_id' => $id, 'student_profile_id' => $student->id,
                        'withdrawn_at' => null, 'created_at' => now(), 'updated_at' => now()])->all();
                    DB::table('session_roster_entries')->upsert($rows, ['tenant_id', 'class_session_id', 'student_profile_id'], ['withdrawn_at', 'updated_at']);
                }
            }
        } elseif ($record) {
            $record->left_at ??= now();
            $record->save();
            $this->withdraw($student, $group->id);
        }
    }

    public function withdraw(StudentProfile $student, ?int $groupId = null): void
    {
        $student->rosterEntries()->forTenant($student->tenant_id)->whereNull('withdrawn_at')->whereHas('classSession', fn ($q) => $q->where('status', 'scheduled')->where('starts_at', '>', now())->when($groupId, fn ($q) => $q->where('group_id', $groupId)))->update(['withdrawn_at' => now()]);
    }

    /**
     * The student's responsible teacher differs from the group's teacher.
     * - Management accounts (canonical owner and delegate) act as one teacher: allowed as is.
     * - A management-held student joining an instructor's group, with no current enrollment under another teacher,
     *   moves to that instructor (the documented "transfer, then enroll" flow in one step). History is untouched.
     * - Anything else would silently take a student away from an instructor, so it still requires an explicit Team transfer.
     */
    private function matchResponsibleTeacher(Group $group, StudentProfile $student): void
    {
        $management = fn (?string $role) => $role === 'owner';
        $studentRole = $student->assigned_teacher_user_role;
        $groupRole = $group->teacher_role instanceof \BackedEnum ? $group->teacher_role->value : $group->teacher_role;
        if ($management($studentRole) && $management($groupRole)) {
            return;
        }
        if ($management($studentRole) && $groupRole === 'instructor') {
            $elsewhere = $student->enrollments()->forTenant($student->tenant_id)->whereNull('left_at')->where('group_id', '!=', $group->id)
                ->whereHas('group', fn ($q) => $q->where('teacher_id', '!=', $group->teacher_id))->exists();
            if (! $elsewhere) {
                $student->forceFill(['assigned_teacher_user_id' => $group->teacher_id, 'assigned_teacher_user_role' => 'instructor'])->save();

                return;
            }
        }
        throw ValidationException::withMessages(['group_ids' => __('team.enrollment_teacher')]);
    }

    private function conflicts(Group $group, StudentProfile $student): void
    {
        $other = $student->enrollments()->forTenant($group->tenant_id)->whereNull('left_at')->where('group_id', '!=', $group->id)->whereHas('group')->pluck('group_id');
        if ($other->isEmpty()) {
            return;
        }
        $dated = ClassSession::forTenant($group->tenant_id)->where('group_id', $group->id)->where('status', 'scheduled')->where('ends_at', '>', now())
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('class_sessions as other_sessions')->where('other_sessions.tenant_id', $group->tenant_id)
                ->whereIn('other_sessions.group_id', $other)->where('other_sessions.status', 'scheduled')
                ->whereColumn('other_sessions.starts_at', '<', 'class_sessions.ends_at')->whereColumn('other_sessions.ends_at', '>', 'class_sessions.starts_at'))->exists();
        $weekly = GroupSchedule::forTenant($group->tenant_id)->where('group_id', $group->id)->where('effective_until', '>=', now()->subDay()->format('Y-m-d'))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('group_schedules as other_rules')->where('other_rules.tenant_id', $group->tenant_id)->whereNull('other_rules.deleted_at')
                ->whereIn('other_rules.group_id', $other)->whereColumn('other_rules.weekday', 'group_schedules.weekday')->whereColumn('other_rules.timezone', 'group_schedules.timezone')
                ->whereColumn('other_rules.effective_from', '<=', 'group_schedules.effective_until')->whereColumn('other_rules.effective_until', '>=', 'group_schedules.effective_from')
                ->whereColumn('other_rules.local_start', '<', 'group_schedules.local_end')->whereColumn('other_rules.local_end', '>', 'group_schedules.local_start'))->exists();
        if ($dated || $weekly) {
            throw ValidationException::withMessages(['group_ids' => __('academic.conflict')]);
        }
    }
}
