<?php

namespace App\Http\Controllers;

use App\Actions\ManageTeam;
use App\Http\Requests\TeamRequest;
use App\Models\StudentProfile;
use App\Models\User;
use App\Policies\TeamPolicy;
use App\Support\DirectorySearch;
use App\Support\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class TeamController
{
    public function index(Request $request)
    {
        $tenant = $request->route('adminTenant') ?? app(TenantContext::class)->get();
        Gate::authorize('view', [TeamPolicy::class, $tenant]);
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'teacher' => ['nullable', 'integer'], 'page' => ['nullable', 'integer', 'min:1'], 'member_page' => ['nullable', 'integer', 'min:1']]);
        $members = User::withTrashed()->forTenant($tenant)->where('role', 'instructor')->withCount('assignedStudents')->orderBy('id')->paginate(12, ['*'], 'member_page')->withQueryString()->through(fn ($u) => ['id' => $u->id, 'name' => ['ar' => $u->name_ar, 'en' => $u->name_en], 'mobile' => $u->mobile, 'username' => $u->username, 'status' => $u->status->value, 'archived' => $u->trashed(), 'version' => $u->auth_version, 'students_count' => $u->assigned_students_count]);
        $choices = User::forTenant($tenant)->whereIn('role', ['owner', 'instructor'])->where('status', 'active')->orderBy('id')->limit(100)->get(['id', 'name_ar', 'name_en'])->map(fn ($u) => ['id' => $u->id, 'name' => ['ar' => $u->name_ar, 'en' => $u->name_en]]);
        $students = StudentProfile::forTenant($tenant)->with(['user', 'assignedTeacher:id,name_ar,name_en']);
        if ($filters['teacher'] ?? null) {
            $students->where('assigned_teacher_user_id', $filters['teacher']);
        }
        if ($filters['search'] ?? null) {
            $students->whereHas('user', fn ($q) => DirectorySearch::text($q, $filters['search']));
        }

        return Inertia::render('TeacherTeam', ['base' => $request->routeIs('admin.*') ? '/admin/tenants/'.$tenant->id : '/'.$tenant->slug, 'canManage' => Gate::allows('manage', [TeamPolicy::class, $tenant]), 'enabled' => $tenant->team_enabled, 'members' => $members, 'teachers' => $choices, 'students' => $students->latest('id')->paginate(15)->withQueryString()->through(fn ($s) => ['id' => $s->id, 'name' => ['ar' => $s->user->name_ar, 'en' => $s->user->name_en], 'teacher_id' => $s->assigned_teacher_user_id, 'teacher_name' => $s->assignedTeacher ? ['ar' => $s->assignedTeacher->name_ar, 'en' => $s->assignedTeacher->name_en] : null]), 'filters' => $filters,
            'management' => ['admin' => $request->routeIs('admin.*'), 'base' => $request->routeIs('admin.*') ? '/admin' : '/'.$tenant->slug, 'name' => ['ar' => $tenant->name_ar, 'en' => $tenant->name_en]]]);
    }

    public function mutate(TeamRequest $request, ManageTeam $action)
    {
        try {
            $result = $action->run($request->user(), $request->tenant(), $request->route('teamOperation'), $request->validated(), $request->route('teamMember') ? (int) $request->route('teamMember') : null);
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                throw ValidationException::withMessages(['username' => __('team.duplicate')]);
            }
            throw $e;
        }

        return response()->json($result)->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
