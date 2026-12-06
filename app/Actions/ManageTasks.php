<?php

namespace App\Actions;

use App\Models\ActivityLog;
use App\Models\Group;
use App\Models\PlatformAdmin;
use App\Models\StudentProfile;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\TaskAssignmentChange;
use App\Models\TaskGroup;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\AcademicPolicy;
use App\Support\InstructorAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ManageTasks
{
    public function run(User|PlatformAdmin $actor, Tenant $tenant, string $operation, array $data, ?Task $task = null, ?TaskAssignment $assignment = null): Task
    {
        return DB::transaction(function () use ($actor, $tenant, $operation, $data, $task, $assignment) {
            $tenant = Tenant::withTrashed()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $actor = InstructorAccess::refreshActor($actor);
            if ($task) {
                $task = Task::forTenant($tenant)->whereKey($task->id)->lockForUpdate()->firstOrFail();
            }
            if ($operation === 'progress') {
                $assignment = TaskAssignment::forTenant($tenant)->where('task_id', $task->id)->whereKey($assignment?->id)->lockForUpdate()->firstOrFail();
                Gate::forUser($actor)->authorize('progress', [$task, $assignment]);
                // Retried identical requests are idempotent, but stale changes cannot overwrite another tab.
                if ($assignment->progress_status === $data['status']) {
                    return $task;
                }
                abort_if($assignment->progress_revision !== (int) $data['expected_revision'], 409, __('tasks.conflict'));
                $previous = $assignment->progress_status;
                $assignment->forceFill(['progress_status' => $data['status'], 'progress_revision' => $assignment->progress_revision + 1,
                    'completed_at' => $data['status'] === 'done' ? now() : null, 'status_changed_at' => now()])->save();
                (new TaskAssignmentChange)->forceFill(['tenant_id' => $tenant->id, 'task_assignment_id' => $assignment->id, 'revision' => $assignment->progress_revision,
                    'previous_status' => $previous, 'status' => $assignment->progress_status, 'actor_user_id' => $actor->id, 'occurred_at' => now()])->save();
            } else {
                Gate::forUser($actor)->authorize('manage', [AcademicPolicy::class, $tenant]);
                InstructorAccess::targets($actor, $tenant, $data);
                if ($task) {
                    Gate::forUser($actor)->authorize('manage', $task);
                }
                if (in_array($operation, ['store', 'update'], true)) {
                    if ($task) {
                        $this->ensure(! $task->published_at && $task->status === 'draft' && ! $task->assignments()->whereHas('submission')->exists(), 'locked');
                        abort_if($task->edit_revision !== (int) ($data['edit_revision'] ?? 0), 409, __('tasks.conflict'));
                    }
                    $groups = Group::forTenant($tenant)->whereIn('id', $data['group_ids'])->where('status', 'active')->pluck('id');
                    $students = StudentProfile::forTenant($tenant)->whereIn('id', $data['student_ids'])->whereHas('user', fn ($u) => $u->whereNull('deleted_at')->where('status', 'active'))->pluck('id');
                    $this->ensure($groups->count() === count($data['group_ids']) && $students->count() === count($data['student_ids']), 'targets');
                    if ($task) {
                        $task->targetGroups()->delete();
                        $task->assignments()->delete();
                    }
                    $task ??= new Task;
                    if (! $task->exists && $actor instanceof User) {
                        $task->forceFill(['assigned_teacher_user_id' => $actor->id, 'assigned_teacher_user_role' => $actor->role->value]);
                    }
                    $task->forceFill(['tenant_id' => $tenant->id, 'title_ar' => $data['title_ar'], 'title_en' => $data['title_en'],
                        'description_ar' => $data['description_ar'], 'description_en' => $data['description_en'], 'instructions_ar' => $data['instructions_ar'] ?? '', 'instructions_en' => $data['instructions_en'] ?? '',
                        'priority' => $data['priority'], 'due_at' => empty($data['due_at']) ? null : CarbonImmutable::parse($data['due_at'])->utc(), 'status' => 'draft'])->save();
                    foreach ($groups as $id) {
                        (new TaskGroup)->forceFill(['tenant_id' => $tenant->id, 'task_id' => $task->id, 'group_id' => $id])->save();
                    }
                    $this->assign($task, $students->all());
                } elseif ($operation === 'publish') {
                    $this->ensure($task->status === 'draft' && ! $task->published_at, 'locked');
                    $groups = $task->targetGroups()->pluck('group_id');
                    $this->ensure(Group::forTenant($tenant)->whereIn('id', $groups)->where('status', 'active')->count() === $groups->count(), 'targets');
                    $ids = StudentProfile::forTenant($tenant)->whereHas('user', fn ($u) => $u->whereNull('deleted_at')->where('status', 'active'))
                        ->where(fn ($s) => $s->whereHas('enrollments', fn ($e) => $e->whereIn('group_id', $groups)->whereNull('left_at'))
                            ->orWhereHas('taskAssignments', fn ($a) => $a->where('task_id', $task->id)->whereNull('revoked_at')))->limit(1001)->pluck('id');
                    $this->ensure($ids->isNotEmpty() && $ids->count() <= 1000, 'targets');
                    // Parent task/assignment are authorized; existence must include every retained
                    // submission and must not reselect the DELETE target via its child scope.
                    $task->assignments()->whereNotIn('student_profile_id', $ids)->whereDoesntHave('submission', fn ($q) => $q->withoutGlobalScope('instructor'))->delete();
                    $this->assign($task, $ids->all());
                    $task->forceFill(['status' => 'published', 'published_at' => now()])->save();
                } elseif ($operation === 'archive') {
                    $task->forceFill(['status' => 'archived'])->save();
                }
                $task->increment('edit_revision');
            }
            (new ActivityLog)->forceFill(['tenant_id' => $tenant->id, 'actor_user_id' => $actor instanceof User ? $actor->id : null,
                'actor_admin_id' => $actor instanceof PlatformAdmin ? $actor->id : null, 'action' => 'task.'.$operation,
                'subject_type' => $assignment ? 'task_assignment' : 'task', 'subject_id' => $assignment?->id ?? $task->id, 'occurred_at' => now()])->save();

            return $task->fresh();
        });
    }

    private function assign(Task $task, array $ids): void
    {
        $existing = $task->assignments()->pluck('student_profile_id')->all();
        foreach (array_chunk(array_diff($ids, $existing), 200) as $chunk) {
            DB::table('task_assignments')->insert(array_map(fn ($id) => ['tenant_id' => $task->tenant_id, 'task_id' => $task->id,
                'student_profile_id' => $id, 'assigned_at' => now(), 'created_at' => now(), 'updated_at' => now()], $chunk));
        }
    }

    private function ensure(bool $condition, string $key): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['task' => __('tasks.'.$key)]);
        }
    }
}
