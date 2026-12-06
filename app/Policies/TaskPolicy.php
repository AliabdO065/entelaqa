<?php

namespace App\Policies;

use App\Models\PlatformAdmin;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\Tenant;
use App\Models\User;
use App\Support\InstructorAccess;
use Illuminate\Auth\Access\Response;

class TaskPolicy
{
    public function manage(User|PlatformAdmin $actor, Task $task): bool
    {
        return app(AcademicPolicy::class)->manage($actor, Tenant::withTrashed()->findOrFail($task->tenant_id)) && InstructorAccess::permits($actor, $task);
    }

    public function view(User|PlatformAdmin $actor, Task $task): Response
    {
        $tenant = Tenant::withTrashed()->findOrFail($task->tenant_id);
        $allowed = $this->manage($actor, $task) || ($actor instanceof PlatformAdmin && app(AcademicPolicy::class)->inspect($actor, $tenant))
            || ($actor instanceof User && $actor->role->value === 'student' && app(AcademicPolicy::class)->inspect($actor, $tenant)
                && ! $task->trashed() && $task->status === 'published' && $task->published_at?->lte(now())
                && $task->assignments()->forTenant($tenant)->whereNull('revoked_at')->whereHas('studentProfile', fn ($s) => $s->whereNull('deleted_at')->where('user_id', $actor->id))->exists());

        return $allowed ? Response::allow() : Response::denyAsNotFound();
    }

    public function assignment(User|PlatformAdmin $actor, Task $task, TaskAssignment $assignment): Response
    {
        $allowed = $task->tenant_id === $assignment->tenant_id && $task->id === $assignment->task_id && $this->view($actor, $task)->allowed()
            && ($this->manage($actor, $task) || $actor instanceof PlatformAdmin || ($assignment->studentProfile->user_id === $actor->id && ! $assignment->revoked_at));

        return $allowed ? Response::allow() : Response::denyAsNotFound();
    }

    public function progress(User|PlatformAdmin $actor, Task $task, TaskAssignment $assignment): bool
    {
        return $actor instanceof User && $actor->role->value === 'student' && $this->assignment($actor, $task, $assignment)->allowed();
    }
}
