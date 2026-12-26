<?php

namespace App\Http\Controllers;

use App\Actions\ImportStudents;
use App\Actions\ManageStudent;
use App\Enums\AccountRole;
use App\Http\Requests\StudentImportRequest;
use App\Http\Requests\StudentOperationRequest;
use App\Http\Requests\StudentRequest;
use App\Models\Portfolio;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Support\DirectoryOrder;
use App\Support\DirectorySearch;
use App\Support\InstructorAccess;
use App\Support\StudentDashboardData;
use App\Support\TenantContext;
use App\Support\WorkspaceModules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class StudentManagementController
{
    private function tenant(Request $request): Tenant
    {
        return $request->route('adminTenant') ?? app(TenantContext::class)->get();
    }

    private function base(Request $request, Tenant $tenant): string
    {
        return $request->routeIs('admin.*') ? '/admin/tenants/'.$tenant->id.'/students' : '/'.$tenant->slug.'/students';
    }

    private function chrome(Request $request, Tenant $tenant, ?StudentProfile $student = null): array
    {
        $isStudent = ! $request->routeIs('admin.*') && $request->user()->role === AccountRole::Student;

        return ['admin' => $request->routeIs('admin.*'), 'base' => $request->routeIs('admin.*') ? '/admin' : '/'.$tenant->slug,
            'student_base' => $isStudent ? '/'.$tenant->slug.'/'.$student->slug : null,
            'name' => ['ar' => $tenant->name_ar, 'en' => $tenant->name_en]];
    }

    public function index(Request $request)
    {
        $global = $request->routeIs('admin.students.index');
        if ($global) {
            Gate::authorize('create', Tenant::class);
        }
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'in:active,suspended,archived'],
            'search_by' => ['nullable', 'in:'.implode(',', DirectorySearch::FIELDS)],
            'workspace_search' => [$global ? 'nullable' : 'prohibited', 'string', 'max:100'], 'workspace_page' => [$global ? 'nullable' : 'prohibited', 'integer', 'min:1', 'max:1000000'],
            'group' => ['nullable', 'integer'], 'grade_level' => ['nullable', 'integer'], 'workspace' => [$global ? 'nullable' : 'prohibited', 'integer', 'exists:tenants,id'], 'page' => ['nullable', 'integer', 'min:1']]);
        $tenant = $global ? (! empty($filters['workspace']) ? Tenant::withTrashed()->findOrFail($filters['workspace']) : null) : $this->tenant($request);
        if ($tenant) {
            Gate::authorize('viewAny', [StudentProfile::class, $tenant]);
        }
        $query = StudentProfile::withTrashed()->whereNull('student_profiles.purged_at')->with(['user', 'gradeLevel', 'tenant' => fn ($q) => $q->withTrashed(), 'groups' => fn ($q) => $q->wherePivotNull('left_at')]);
        if ($tenant) {
            $query->forTenant($tenant);
        }
        if (($search = $filters['search'] ?? null) && ! DirectorySearch::identifiers($query, $search, $filters['search_by'] ?? 'all', 'user')) {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn ($q) => DirectorySearch::text($q, $search, [], ['slug'])->orWhereHas('user', fn ($u) => DirectorySearch::text($u, $search))
                ->orWhereHas('groups', fn ($g) => $g->whereNull('enrollments.left_at')->where(fn ($g) => $g->where('name_ar', 'like', $like)->orWhere('name_en', 'like', $like)))
                ->orWhereHas('gradeLevel', fn ($g) => $g->where(fn ($g) => $g->where('name_ar', 'like', $like)->orWhere('name_en', 'like', $like))));
        }
        if ($status = $filters['status'] ?? null) {
            $query->whereHas('user', fn ($q) => $q->where('status', $status));
        }
        if ($group = $filters['group'] ?? null) {
            $query->whereHas('enrollments', fn ($q) => $q->where('group_id', $group)->whereNull('left_at'));
        }
        if ($grade = $filters['grade_level'] ?? null) {
            $query->where('grade_level_id', $grade);
        }

        $workspacePage = null;
        $workspaces = collect();
        if ($global) {
            $choices = Tenant::withTrashed()->select(['id', 'name_ar', 'name_en']);
            if ($term = $filters['workspace_search'] ?? null) {
                $choices->where(fn ($q) => DirectorySearch::text($q, $term, ['name_ar', 'name_en'], ['slug'])->orWhereHas('owner', fn ($u) => DirectorySearch::text($u, $term, ['name_ar', 'name_en'], [])));
            }
            $workspacePage = $choices->orderBy('id')->paginate(20, ['*'], 'workspace_page')->withQueryString()
                ->through(fn ($t) => ['id' => $t->id, 'name' => ['ar' => $t->name_ar, 'en' => $t->name_en]]);
            $workspaces = collect($workspacePage->items());
            if ($tenant && ! $workspaces->contains('id', $tenant->id)) {
                $workspaces->prepend(['id' => $tenant->id, 'name' => ['ar' => $tenant->name_ar, 'en' => $tenant->name_en]]);
            }
        }

        return Inertia::render('StudentManagement', ['students' => DirectoryOrder::apply($query, $request, [
            'name' => User::select('name_ar')->whereColumn('users.id', 'student_profiles.user_id')->whereColumn('users.tenant_id', 'student_profiles.tenant_id')->withTrashed()->limit(1),
            'status' => User::select('status')->whereColumn('users.id', 'student_profiles.user_id')->whereColumn('users.tenant_id', 'student_profiles.tenant_id')->withTrashed()->limit(1),
            'slug' => 'student_profiles.slug', 'created_at' => 'student_profiles.created_at',
        ])->paginate(15)->withQueryString()->through(fn ($s) => $this->dto($s, $request, true)),
            'filters' => $filters, 'options' => $tenant ? $this->options($tenant) : ['groups' => [], 'grade_levels' => []],
            'workspaces' => $workspaces->values(), 'workspacePagination' => $workspacePage,
            'workspace' => $tenant ? ['id' => $tenant->id, 'name' => ['ar' => $tenant->name_ar, 'en' => $tenant->name_en]] : null,
            'canManage' => $tenant && Gate::allows('create', [StudentProfile::class, $tenant]),
            'base' => $tenant ? $this->base($request, $tenant) : null, 'management' => $tenant ? $this->chrome($request, $tenant) : ['admin' => true, 'base' => '/admin', 'name' => ['ar' => 'إدارة المنصة', 'en' => 'Platform administration']]]);
    }

    public function store(StudentRequest $request, ManageStudent $action)
    {
        $result = $action->save($request->user(), $request->tenant(), $request->validated(), null, $request->file('photo'));

        return $this->json(['created' => true, 'credentials' => [$result['credentials']]], 201);
    }

    public function update(StudentRequest $request, ManageStudent $action)
    {
        $action->save($request->user(), $request->tenant(), $request->validated(), $request->route('managedStudent'), $request->file('photo'));

        return $this->json(['saved' => true]);
    }

    public function operation(StudentOperationRequest $request, ManageStudent $action)
    {
        $ids = $request->route('managedStudent') ? [$request->route('managedStudent')->id] : $request->validated('ids');
        $credentials = $action->operate($request->user(), $request->tenant(), $ids, $request->validated());

        return $this->json(['saved' => true, 'credentials' => $credentials]);
    }

    public function import(StudentImportRequest $request, ImportStudents $action)
    {
        if ($request->route('operation') === 'confirm') {
            $request->validate(['preview_token' => ['required', 'string'], 'confirmed' => ['accepted']]);

            return $this->json(['credentials' => $action->confirm($request->user(), $request->tenant(), $request->file('file'), $request->validated('preview_token'))], 201);
        }

        return $this->json($action->preview($request->user(), $request->tenant(), $request->file('file')));
    }

    public function show(Request $request)
    {
        $student = $request->route('managedStudent') ?? $request->route('studentSlug');
        Gate::authorize('view', $student);
        $tenant = $request->routeIs('admin.*') ? $this->tenant($request) : app(TenantContext::class)->get();
        $module = ['grades' => 'assessments', 'exams' => 'assessments', 'attendance' => 'progress', 'tasks' => 'progress'][$request->route('section')] ?? null;
        abort_if($module && ! $request->routeIs('admin.*') && ! WorkspaceModules::allows($tenant, $module), 404);
        if ($request->route('studentSlug') && $request->segment(2) !== $student->slug) {
            $suffix = $request->route('section') ? '/'.$request->route('section') : '';

            return redirect('/'.$tenant->slug.'/'.$student->slug.$suffix)->header('Cache-Control', 'private, no-store');
        }
        $staff = InstructorAccess::staff($request->user());
        $section = $request->route('section', 'overview');
        $student->load(['user', 'gradeLevel', 'groups' => fn ($q) => $q->wherePivotNull('left_at')]);
        if (! $staff && $section === 'overview') {
            $profile = '/'.$tenant->slug.'/'.$student->slug;

            return Inertia::render('StudentDashboard', ['student' => $this->dto($student, $request, false),
                'dashboard' => app(StudentDashboardData::class)->forStudent($student, '/'.$tenant->slug, $profile),
                'management' => $this->chrome($request, $tenant, $student), 'timezone' => $tenant->timezone]);
        }
        if (! $staff && $section === 'tasks') {
            return app(TaskController::class)->index($request);
        }
        $records = $this->records($student, $section, $staff);

        return Inertia::render('ManagedStudentProfile', ['student' => $this->dto($student, $request, $staff), 'section' => $section,
            'records' => $records, 'staff' => $staff, 'timezone' => $tenant->timezone, 'canManage' => $staff && Gate::allows('update', $student),
            'options' => $staff ? $this->options($tenant) : null, 'management' => $this->chrome($request, $tenant, $student)]);
    }

    public function photo(Request $request)
    {
        $student = $request->route('managedStudent') ?? $request->route('studentSlug');
        Gate::authorize('view', $student);
        $path = $student->photo_path;
        abort_unless($path && str_starts_with($path, 'student-photos/'.$student->tenant_id.'/'.$student->id.'/') && ! str_contains($path, '..') && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function dto(StudentProfile $student, Request $request, bool $staff): array
    {
        $student->loadMissing(['tenant' => fn ($q) => $q->withTrashed()]);
        $tenant = $student->tenant;
        $url = $request->routeIs('admin.*') ? '/admin/tenants/'.$student->tenant_id.'/students/'.$student->id : '/'.$tenant->slug.'/'.$student->slug;
        $portfolio = $request->route('section') === 'account' ? Portfolio::forTenant($tenant)->where('user_id', $student->user_id)->first(['handle', 'published']) : null;

        return ['id' => $student->id, 'name' => ['ar' => $student->user->name_ar, 'en' => $student->user->name_en], 'slug' => $student->slug,
            'mobile' => $student->user->mobile, 'username' => $student->user->username, 'status' => $student->user->status->value, 'archived' => $student->trashed(),
            'portfolio_url' => $portfolio ? '/'.$portfolio->handle : null, 'portfolio_published' => $portfolio?->published ?? false,
            'grade_level_id' => $student->grade_level_id, 'grade_level' => $student->gradeLevel ? ['ar' => $student->gradeLevel->name_ar, 'en' => $student->gradeLevel->name_en] : null,
            'groups' => $student->groups->map(fn ($g) => ['id' => $g->id, 'name' => ['ar' => $g->name_ar, 'en' => $g->name_en]]),
            'workspace' => ['ar' => $tenant->name_ar, 'en' => $tenant->name_en], 'url' => $url, 'manage_url' => $staff ? $this->base($request, $tenant).'/'.$student->id : null,
            'photo_url' => $student->photo_path ? $url.'/photo' : null, 'biography' => $student->biography,
            'card_url' => $url.'/card', 'must_change_password' => $student->user->must_change_password, 'created_at' => $student->created_at->toIso8601String(),
            // One-click private (one-to-one) class endpoint; the academic routes share the tenant/admin prefix.
            'private_class_url' => $staff ? ($request->routeIs('admin.*') ? '/admin/tenants/'.$student->tenant_id : '/'.$tenant->slug).'/groups/private' : null,
            ...($staff ? ['guardian_name' => $student->guardian_name, 'guardian_mobile' => $student->guardian_mobile, 'teacher_notes' => $student->teacher_notes] : [])];
    }

    private function options(Tenant $tenant): array
    {
        $map = fn ($rows) => $rows->map(fn ($r) => ['id' => $r->id, 'name' => ['ar' => $r->name_ar, 'en' => $r->name_en]]);

        return ['groups' => $map($tenant->groups()->where('status', 'active')->orderBy('id')->get()), 'grade_levels' => $map($tenant->gradeLevels()->orderBy('position')->get())];
    }

    private function records(StudentProfile $student, string $section, bool $staff): mixed
    {
        $query = match ($section) {
            'grades' => $student->assessmentResults()->forTenant($student->tenant_id)->whereHas('assessment')
                ->when(! $staff, fn ($q) => $q->where('published_at', '<=', now())->whereHas('assessment', fn ($q) => $q->where('status', '!=', 'archived')->where('results_published_at', '<=', now())))->with('assessment'),
            'exams' => $student->assessmentRecipients()->forTenant($student->tenant_id)->whereNull('revoked_at')
                ->whereHas('assessment', fn ($q) => $q->where('mode', 'online')->when(! $staff, fn ($q) => $q->whereNotIn('status', ['draft', 'archived'])->where('published_at', '<=', now())))->with('assessment'),
            'attendance' => $student->attendanceRecords()->forTenant($student->tenant_id)->whereHas('classSession')->with('classSession'),
            // Lessons stay listed until they end so an in-progress lesson keeps its join link; nearest first.
            'schedule' => $student->rosterEntries()->forTenant($student->tenant_id)->whereNull('withdrawn_at')->whereHas('classSession', fn ($q) => $q->where('ends_at', '>', now())->where('status', 'scheduled')
                ->whereHas('group', fn ($g) => $g->where('status', 'active')->whereHas('enrollments', fn ($e) => $e->where('student_profile_id', $student->id)->whereNull('left_at'))))
                ->join('class_sessions as lesson', fn ($join) => $join->on('lesson.id', '=', 'session_roster_entries.class_session_id')->on('lesson.tenant_id', '=', 'session_roster_entries.tenant_id'))
                ->select('session_roster_entries.*')->orderBy('lesson.starts_at')->with('classSession'),
            'tasks' => $student->taskAssignments()->forTenant($student->tenant_id)->whereNull('revoked_at')
                ->whereHas('task', fn ($q) => $q->when(! $staff, fn ($q) => $q->where('status', 'published')->where('published_at', '<=', now())))->with('task'),
            default => null,
        };
        if (! $query) {
            return null;
        }

        $page = $query->orderByDesc($section === 'schedule' ? 'session_roster_entries.id' : 'id')->paginate(15)->withQueryString();
        $attempts = $section === 'exams' ? $student->assessmentAttempts()->forTenant($student->tenant_id)
            ->whereIn('assessment_id', $page->getCollection()->pluck('assessment_id'))->get(['assessment_id', 'status', 'submitted_at'])->keyBy('assessment_id') : collect();

        return $page->through(function ($row) use ($section, $attempts, $student) {
            $item = match ($section) {
                'grades', 'exams' => $row->assessment, 'tasks' => $row->task, default => $row->classSession
            };

            return ['id' => $row->id, 'title' => ['ar' => $item->title_ar, 'en' => $item->title_en],
                'url' => in_array($section, ['exams', 'grades'], true) ? (request()->routeIs('admin.*') ? '/admin/tenants/'.$student->tenant_id : '/'.app(TenantContext::class)->get()->slug).'/exams/'.$item->id : null,
                'value' => $section === 'grades' ? $row->mark.' / '.$item->maximum_mark : null,
                'status' => $section === 'attendance' ? $row->status->value : ($section === 'exams' ? ($attempts->get($row->assessment_id)?->status->value ?? $row->assessment->status->value) : null),
                'date' => match ($section) {
                    'grades' => $row->graded_at?->toIso8601String(), 'exams' => $item->opens_at?->toIso8601String(), 'tasks' => $item->due_at?->toIso8601String(), default => $item->starts_at?->toIso8601String()
                },
                // Relative join endpoint only; the provider URL itself is never serialized here.
                'join_url' => $section === 'schedule' && $item->meeting_url ? (request()->routeIs('admin.*') ? '/admin/tenants/'.$student->tenant_id : '/'.app(TenantContext::class)->get()->slug).'/sessions/'.$item->id.'/join' : null];
        });
    }

    private function json(array $data, int $status = 200)
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
