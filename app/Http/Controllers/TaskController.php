<?php

namespace App\Http\Controllers;

use App\Actions\ManageTasks;
use App\Http\Requests\TaskRequest;
use App\Models\Group;
use App\Models\StudentProfile;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\Tenant;
use App\Policies\AcademicPolicy;
use App\Support\InstructorAccess;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class TaskController
{
    private function tenant(Request $r): Tenant
    {
        return $r->route('adminTenant') ?? app(TenantContext::class)->get();
    }

    private function base(Request $r): string
    {
        return $r->routeIs('admin.*') ? '/admin/tenants/'.$this->tenant($r)->id : '/'.$this->tenant($r)->slug;
    }

    private function staff(Request $r): bool
    {
        return InstructorAccess::staff($r->user());
    }

    private function chrome(Request $r): array
    {
        $t = $this->tenant($r);
        $student = ! $this->staff($r) ? StudentProfile::forTenant($t)->where('user_id', $r->user()->id)->firstOrFail() : null;

        return ['admin' => $r->routeIs('admin.*'), 'base' => $r->routeIs('admin.*') ? '/admin' : '/'.$t->slug,
            'student_base' => $student ? '/'.$t->slug.'/'.$student->slug : null, 'name' => ['ar' => $t->name_ar, 'en' => $t->name_en]];
    }

    public function index(Request $r)
    {
        $staff = $this->staff($r);
        $tenant = $this->tenant($r);
        Gate::authorize('inspect', [AcademicPolicy::class, $tenant]);
        $f = $r->validate(['search' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', $staff ? 'in:draft,published,archived' : 'in:todo,in_progress,done'], 'page' => ['nullable', 'integer', 'min:1']]);
        $tasks = Task::forTenant($tenant);
        if ($staff) {
            $tasks->withCount(['assignments', 'assignments as done_count' => fn ($q) => $q->where('progress_status', 'done')]);
        }
        if (! $staff) {
            $tasks->where('status', 'published')->where('published_at', '<=', now())->whereHas('assignments', fn ($q) => $q->whereNull('revoked_at')->whereHas('studentProfile', fn ($s) => $s->where('user_id', $r->user()->id)))
                ->with(['assignments' => fn ($q) => $q->whereNull('revoked_at')->whereHas('studentProfile', fn ($s) => $s->where('user_id', $r->user()->id))]);
        }
        if ($f['search'] ?? null) {
            $like = '%'.addcslashes($f['search'], '%_\\').'%';
            $tasks->where(fn ($q) => $q->where('title_ar', 'like', $like)->orWhere('title_en', 'like', $like));
        }
        if ($f['status'] ?? null) {
            if ($staff) {
                $tasks->where('status', $f['status']);
            } else {
                $tasks->whereHas('assignments', fn ($a) => $a->where('progress_status', $f['status'])->whereNull('revoked_at')->whereHas('studentProfile', fn ($s) => $s->where('user_id', $r->user()->id)));
            }
        }

        return Inertia::render('Tasks', ['tasks' => $tasks->orderByDesc('id')->paginate(15)->withQueryString()->through(fn ($t) => $this->dto($t, $r) + ($staff
            ? ['total' => $t->assignments_count, 'done' => $t->done_count]
            : ['assignment' => $this->assignmentDto($t->assignments->first(), false)])), 'staff' => $staff, 'filters' => $f,
            'canManage' => $staff && Gate::allows('manage', [AcademicPolicy::class, $tenant]), 'base' => $this->base($r), 'management' => $this->chrome($r)]);
    }

    public function editor(Request $r)
    {
        Gate::authorize('manage', [AcademicPolicy::class, $this->tenant($r)]);
        $task = $r->route('managedTask');
        if ($task) {
            Gate::authorize('manage', $task);
        }

        return Inertia::render('TaskEditor', ['task' => $task ? $this->dto($task, $r) + ['group_ids' => $task->targetGroups()->pluck('group_id'),
            'students' => $task->assignments()->with('studentProfile.user')->limit(1000)->get()->map(fn ($a) => ['id' => $a->student_profile_id, 'name' => ['ar' => $a->studentProfile->user->name_ar, 'en' => $a->studentProfile->user->name_en]])] : null,
            'groups' => Group::forTenant($this->tenant($r))->where('status', 'active')->orderBy('id')->limit(300)->get()->map(fn ($g) => ['id' => $g->id, 'name' => ['ar' => $g->name_ar, 'en' => $g->name_en]]),
            'base' => $this->base($r), 'management' => $this->chrome($r)]);
    }

    public function show(Request $r)
    {
        $task = $r->route('managedTask');
        Gate::authorize('view', $task);
        $staff = $this->staff($r);
        $f = $r->validate(['status' => ['nullable', 'in:todo,in_progress,done'], 'page' => ['nullable', 'integer', 'min:1']]);
        $rows = $task->assignments()->forTenant($this->tenant($r));
        if (! $staff) {
            $rows->whereNull('revoked_at')->whereHas('studentProfile', fn ($s) => $s->where('user_id', $r->user()->id));
        }
        $counts = $staff ? (clone $rows)->selectRaw('progress_status, COUNT(*) AS total')->groupBy('progress_status')->pluck('total', 'progress_status')->map(fn ($v) => (int) $v)->all() : null;
        if ($f['status'] ?? null) {
            $rows->where('progress_status', $f['status']);
        }

        return Inertia::render('TaskDetail', ['task' => $this->dto($task, $r), 'staff' => $staff, 'counts' => $counts,
            'assignments' => $rows->with('studentProfile.user')->orderBy('id')->paginate(25)->withQueryString()->through(fn ($a) => $this->assignmentDto($a, $staff)),
            'canManage' => $staff && Gate::allows('manage', $task), 'base' => $this->base($r), 'management' => $this->chrome($r), 'filters' => $f]);
    }

    public function history(Request $r)
    {
        $task = $r->route('managedTask');
        $assignment = $r->route('taskAssignment');
        Gate::authorize('assignment', [$task, $assignment]);
        $r->validate(['page' => ['nullable', 'integer', 'min:1']]);

        return response()->json(['changes' => $assignment->changes()->forTenant($this->tenant($r))->orderByDesc('revision')->paginate(20)->through(fn ($c) => $c->only(['revision', 'previous_status', 'status', 'occurred_at']))])->header('Cache-Control', 'private, no-store');
    }

    public function mutate(TaskRequest $r, ManageTasks $action)
    {
        $task = $action->run($r->user(), $this->tenant($r), $r->route('taskOperation'), $r->validated(), $r->route('managedTask'), $r->route('taskAssignment'));

        $response = ['saved' => true, 'url' => $this->base($r).'/tasks/'.$task->id];
        if ($r->route('taskOperation') === 'progress') {
            $response['assignment'] = $this->assignmentDto($r->route('taskAssignment')->fresh(), false);
        }

        return response()->json($response)->header('Cache-Control', 'private, no-store');
    }

    private function dto(Task $t, Request $r): array
    {
        return ['id' => $t->id, 'title' => ['ar' => $t->title_ar, 'en' => $t->title_en], 'description' => ['ar' => $t->description_ar ?? '', 'en' => $t->description_en ?? ''],
            'instructions' => ['ar' => $t->instructions_ar, 'en' => $t->instructions_en], 'priority' => $t->priority, 'status' => $t->status, 'revision' => $t->edit_revision,
            'due_at' => $t->due_at?->toIso8601String(), 'url' => $this->base($r).'/tasks/'.$t->id];
    }

    private function assignmentDto(TaskAssignment $a, bool $staff): array
    {
        return ['id' => $a->id, 'status' => $a->progress_status, 'revision' => $a->progress_revision, 'completed_at' => $a->completed_at?->toIso8601String(),
            ...($staff ? ['name' => ['ar' => $a->studentProfile->user->name_ar, 'en' => $a->studentProfile->user->name_en], 'revoked' => (bool) $a->revoked_at] : [])];
    }
}
