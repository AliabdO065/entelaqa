<?php

namespace App\Support;

use App\Enums\AccountRole;
use App\Models\Group;
use App\Models\PlatformAdmin;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** Additional per-instructor boundary; tenant scoping and Policies remain mandatory. */
final class InstructorAccess
{
    public static function actor(): ?User
    {
        // Public opt-in portfolios remain public even when an instructor is signed in.
        if (request()->route() && ! request()->routeIs('tenant.*')) {
            return null;
        }
        $actor = Auth::guard('web')->user();

        return Auth::getDefaultDriver() === 'web' && $actor instanceof User && $actor->role === AccountRole::Instructor ? $actor : null;
    }

    public static function staff(User|PlatformAdmin $actor): bool
    {
        return $actor instanceof PlatformAdmin || in_array($actor->role, [AccountRole::Owner, AccountRole::Instructor], true);
    }

    public static function refreshActor(User|PlatformAdmin $actor): User|PlatformAdmin
    {
        $fresh = $actor->fresh();
        abort_unless($fresh, 403);
        if ($actor instanceof User && $actor->role === AccountRole::Instructor) {
            abort_unless($fresh->auth_version === $actor->auth_version && $fresh->role === AccountRole::Instructor, 403);
        }

        return $fresh;
    }

    public static function scope(Builder $query, ?User $actor = null): void
    {
        $actor ??= self::actor();
        if (! $actor || $actor->role !== AccountRole::Instructor) {
            return;
        }
        $table = $query->getModel()->getTable();
        $query->where($table.'.tenant_id', $actor->tenant_id);
        match ($table) {
            'student_profiles','assessments','tasks' => $query->where($table.'.assigned_teacher_user_id', $actor->id),
            'groups','class_sessions' => $query->where($table.'.teacher_id', $actor->id),
            'school_years','terms','grade_levels','subjects' => null,
            'learning_resources' => $query->where($table.'.audience_teacher_user_id', $actor->id),
            'activity_logs' => $query->where('actor_user_id', $actor->id),
            default => self::childScope($query, $actor, $table),
        };
        if (in_array($table, ['assessments', 'tasks'], true)) {
            // Published targets are immutable: after a transfer, owner/admin must manage
            // a mixed-history paper/task. An assistant must not release/close/archive it
            // using only a scoped subset of attempts or assignments.
            [$targets, $foreign] = $table === 'assessments' ? ['assessment_recipients', 'assessment_id'] : ['task_assignments', 'task_id'];
            $query->whereNotExists(fn ($q) => $q->selectRaw('1')->from($targets.' as instructor_targets')
                ->join('student_profiles as instructor_target_students', fn ($j) => $j->on('instructor_target_students.tenant_id', '=', 'instructor_targets.tenant_id')->on('instructor_target_students.id', '=', 'instructor_targets.student_profile_id'))
                ->whereColumn('instructor_targets.tenant_id', $table.'.tenant_id')->whereColumn('instructor_targets.'.$foreign, $table.'.id')
                ->whereNull('instructor_targets.revoked_at')->where(fn ($s) => $s->whereNull('instructor_target_students.assigned_teacher_user_id')->orWhere('instructor_target_students.assigned_teacher_user_id', '<>', $actor->id)));
        }
    }

    private static function childScope(Builder $query, User $actor, string $table): void
    {
        $parents = ['attendance_records' => ['class_sessions', 'class_session_id', 'teacher_id'], 'session_roster_entries' => ['class_sessions', 'class_session_id', 'teacher_id'], 'assessment_attempts' => ['assessments', 'assessment_id', 'assigned_teacher_user_id'], 'assessment_results' => ['assessments', 'assessment_id', 'assigned_teacher_user_id'], 'assessment_recipients' => ['assessments', 'assessment_id', 'assigned_teacher_user_id'], 'task_assignments' => ['tasks', 'task_id', 'assigned_teacher_user_id']];
        if (isset($parents[$table])) {
            [$parent,$fk,$owner] = $parents[$table];
            $query->whereExists(fn ($q) => $q->selectRaw('1')->from($parent.' as instructor_resource')->whereColumn('instructor_resource.tenant_id', $table.'.tenant_id')->whereColumn('instructor_resource.id', $table.'.'.$fk)->where('instructor_resource.'.$owner, $actor->id));
        }
        $columns = [
            'student_reports' => 'student_profile_id', 'enrollments' => 'student_profile_id', 'student_slugs' => 'student_profile_id', 'student_cards' => 'student_profile_id',
            'session_roster_entries' => 'student_profile_id', 'attendance_records' => 'student_profile_id',
            'assessment_attempts' => 'student_profile_id', 'assessment_results' => 'student_profile_id', 'assessment_recipients' => 'student_profile_id',
            'task_assignments' => 'student_profile_id',
        ];
        if (isset($columns[$table])) {
            $query->whereExists(fn ($q) => $q->selectRaw('1')->from('student_profiles as instructor_students')->whereColumn('instructor_students.tenant_id', $table.'.tenant_id')->whereColumn('instructor_students.id', $table.'.'.$columns[$table])->where('instructor_students.assigned_teacher_user_id', $actor->id));

            return;
        }
        $parents = ['group_schedules' => ['groups', 'group_id', 'teacher_id'], 'assessment_groups' => ['assessments', 'assessment_id', 'assigned_teacher_user_id'], 'questions' => ['assessments', 'assessment_id', 'assigned_teacher_user_id'], 'task_groups' => ['tasks', 'task_id', 'assigned_teacher_user_id']];
        if (isset($parents[$table])) {
            [$parent,$fk,$owner] = $parents[$table];
            $query->whereExists(fn ($q) => $q->selectRaw('1')->from($parent.' as instructor_parent')->whereColumn('instructor_parent.tenant_id', $table.'.tenant_id')->whereColumn('instructor_parent.id', $table.'.'.$fk)->where('instructor_parent.'.$owner, $actor->id));

            return;
        }
        // Children reachable only through an already authorized parent are still fail-closed.
        $relations = ['question_options' => ['question', 'questions'], 'attempt_answers' => ['attempt', 'assessment_attempts'], 'task_assignment_changes' => ['assignment', 'task_assignments'], 'attendance_changes' => ['attendanceRecord', 'attendance_records'], 'task_submissions' => ['assignment', 'task_assignments']];
        if (isset($relations[$table]) && method_exists($query->getModel(), $relations[$table][0])) {
            $query->whereHas($relations[$table][0]);

            return;
        }
        $query->whereRaw('1 = 0');
    }

    public static function permits(User|PlatformAdmin $actor, Model $record): bool
    {
        if (! $actor instanceof User || $actor->role !== AccountRole::Instructor) {
            return true;
        }
        $query = $record->newQueryWithoutScopes()->whereKey($record->getKey());
        self::scope($query, $actor);

        return $query->exists();
    }

    public static function targets(User|PlatformAdmin $actor, Tenant $tenant, array $data): void
    {
        if (! $actor instanceof User || $actor->role !== AccountRole::Instructor) {
            return;
        }
        foreach (['student_ids' => [StudentProfile::class, 'assigned_teacher_user_id'], 'group_ids' => [Group::class, 'teacher_id'], 'group_id' => [Group::class, 'teacher_id']] as $field => [$model,$column]) {
            if (! isset($data[$field])) {
                continue;
            }
            $ids = is_array($data[$field]) ? $data[$field] : [$data[$field]];
            abort_unless($model::forTenant($tenant)->where($column, $actor->id)->whereKey($ids)->count() === count(array_unique($ids)), 404);
        }
    }

    public static function prepare(Model $record): void
    {
        $table = $record->getTable();
        if (in_array($table, ['student_profiles', 'assessments', 'tasks'], true) && ! $record->exists && ! $record->assigned_teacher_user_id) {
            $actor = self::actor();
            $teacher = $actor && $actor->tenant_id === $record->tenant_id ? $actor : User::where('tenant_id', $record->tenant_id)->where('role', 'owner')->where('workspace_delegate', false)->first();
            if ($teacher) {
                $record->assigned_teacher_user_id = $teacher->id;
                $record->assigned_teacher_user_role = $teacher->role->value;
            }
        }
        $columns = ['groups' => ['teacher_id', 'teacher_role'], 'class_sessions' => ['teacher_id', 'teacher_role'], 'attendance_records' => ['marked_by_user_id', 'marked_by_user_role'], 'assessment_results' => ['graded_by_user_id', 'graded_by_user_role'], 'attendance_changes' => ['actor_user_id', 'actor_user_role']];
        if (isset($columns[$table])) {
            [$id,$role] = $columns[$table];
            if ($record->{$id}) {
                $value = User::withTrashed()->whereKey($record->{$id})->first()?->role;
                if (in_array($value, [AccountRole::Owner, AccountRole::Instructor], true)) {
                    $record->{$role} = $value->value;
                }
            }
        }
    }
}
