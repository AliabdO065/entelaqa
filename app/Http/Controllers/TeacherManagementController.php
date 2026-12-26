<?php

namespace App\Http\Controllers;

use App\Actions\ManageWorkspace;
use App\Actions\PurgeWorkspace;
use App\Enums\AccountRole;
use App\Http\Requests\WorkspaceLifecycleRequest;
use App\Http\Requests\WorkspaceRequest;
use App\Models\AssessmentResult;
use App\Models\Group;
use App\Models\PlatformAdmin;
use App\Models\Portfolio;
use App\Models\StudentProfile;
use App\Models\Task;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\AcademicPolicy;
use App\Rules\PasswordBytes;
use App\Support\DirectoryOrder;
use App\Support\DirectorySearch;
use App\Support\Identity;
use App\Support\StaffDashboardData;
use App\Support\StudyTools;
use App\Support\TenantContext;
use App\Support\WorkspaceSlugs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class TeacherManagementController
{
    public function index(Request $request)
    {
        Gate::authorize('create', Tenant::class);
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'search_by' => ['nullable', 'in:'.implode(',', DirectorySearch::FIELDS)], 'status' => ['nullable', 'in:active,suspended,archived'], 'page' => ['nullable', 'integer', 'min:1']]);
        $query = Tenant::withTrashed()->with('owner')->withCount(['studentProfiles', 'groups']);
        if (($search = $filters['search'] ?? null) && ! DirectorySearch::identifiers($query, $search, $filters['search_by'] ?? 'all', 'owner')) {
            $query->where(fn ($q) => DirectorySearch::text($q, $search, ['name_ar', 'name_en'], ['slug'])->orWhereHas('owner', fn ($u) => DirectorySearch::text($u, $search)));
        }
        if ($status = $filters['status'] ?? null) {
            $query->where('status', $status);
        }

        return Inertia::render('TeacherManagement', ['workspaces' => DirectoryOrder::apply($query, $request, ['name' => 'tenants.name_ar', 'status' => 'tenants.status', 'students' => 'student_profiles_count', 'created_at' => 'tenants.created_at', 'owner' => User::select('name_ar')->whereColumn('users.tenant_id', 'tenants.id')->where('role', 'owner')->where('workspace_delegate', false)->limit(1)])->paginate(12)->withQueryString()->through(fn ($t) => $this->dto($t)),
            'filters' => ['search' => $filters['search'] ?? '', 'status' => $filters['status'] ?? '', 'search_by' => $filters['search_by'] ?? 'all'],
            'metrics' => ['total' => Tenant::withTrashed()->count(), 'active' => Tenant::where('status', 'active')->count(),
                'suspended' => Tenant::where('status', 'suspended')->count(), 'students' => StudentProfile::count()],
            'summary' => $request->routeIs('admin.index') ? app(StaffDashboardData::class)->platform() : null,
            'management' => $this->chrome($request), 'section' => $request->routeIs('admin.index') ? 'overview' : 'teachers']);
    }

    public function show(Request $request, Tenant $adminTenant)
    {
        Gate::authorize('inspect', $adminTenant);
        if ($request->route('section') === 'students') {
            return app(StudentManagementController::class)->index($request);
        }
        if (in_array($request->route('section'), ['groups', 'sessions'], true)) {
            return app(AcademicController::class)->index($request);
        }
        if (in_array($request->route('section'), ['assessments', 'grades'], true)) {
            return redirect('/admin/tenants/'.$adminTenant->id.($request->route('section') === 'grades' ? '/grades' : '/exams'));
        }
        if ($request->route('section') === 'tasks') {
            return redirect('/admin/tenants/'.$adminTenant->id.'/tasks');
        }

        return $this->overview($request, $adminTenant);
    }

    public function dashboard(Request $request)
    {
        if ($request->user()->role === AccountRole::Student) {
            return redirect(Identity::home($request->user()));
        }
        $tenant = app(TenantContext::class)->get();
        if ($request->user()->role === AccountRole::Instructor) {
            Gate::authorize('manage', [AcademicPolicy::class, $tenant]);

            return Inertia::render('InstructorDashboard', [
                'counts' => ['students' => StudentProfile::forTenant($tenant)->count(), 'groups' => Group::forTenant($tenant)->count(), 'tasks' => Task::forTenant($tenant)->count()],
                'summary' => app(StaffDashboardData::class)->workspace($tenant, '/'.$tenant->slug),
                'management' => ['admin' => false, 'base' => '/'.$tenant->slug, 'name' => ['ar' => $tenant->name_ar, 'en' => $tenant->name_en]],
                'name' => ['ar' => $request->user()->name_ar, 'en' => $request->user()->name_en], 'timezone' => $tenant->timezone,
            ]);
        }
        Gate::authorize('manage', $tenant);

        return $this->overview($request, $tenant);
    }

    private function overview(Request $request, Tenant $tenant)
    {
        $section = $request->route('section', $request->routeIs('tenant.students.index') ? 'students' : 'overview');
        $model = match ($section) {
            'students' => $tenant->studentProfiles()->with('user'), 'groups' => $tenant->groups(),
            'sessions' => $tenant->classSessions(), 'assessments' => $tenant->assessments(),
            'grades' => AssessmentResult::forTenant($tenant)->with('assessment'), 'tasks' => $tenant->tasks(), default => null
        };
        $records = $model?->orderByDesc('id')->paginate(15)->through(function ($row) use ($section, $tenant, $request) {
            $name = $section === 'students' ? ['ar' => $row->user?->name_ar, 'en' => $row->user?->name_en]
                : ($section === 'grades' ? ['ar' => $row->assessment?->title_ar ?? '', 'en' => $row->assessment?->title_en ?? '']
                : ['ar' => $row->title_ar ?? $row->name_ar ?? '', 'en' => $row->title_en ?? $row->name_en ?? '']);

            return ['id' => $row->id, 'name' => $name, 'value' => $section === 'grades' ? $row->mark : null,
                'url' => $section === 'students' ? ($request->routeIs('admin.*') ? '/admin/tenants/'.$tenant->id.'/students/'.$row->id : '/'.$tenant->slug.'/'.$row->slug) : null];
        });

        return Inertia::render('WorkspaceManagement', ['workspace' => $this->dto($tenant->load('owner')),
            'publicProfileUrl' => ($profile = Portfolio::forTenant($tenant)->where('user_id', $tenant->owner->id)->where('published', true)->first(['handle'])) ? '/'.$profile->handle : '/'.$tenant->slug,
            'summary' => $section === 'overview' ? app(StaffDashboardData::class)->workspace($tenant, $request->routeIs('admin.*') ? '/admin/tenants/'.$tenant->id : '/'.$tenant->slug) : null,
            'timezone' => $tenant->timezone,
            'section' => $section, 'records' => $records, 'management' => $this->chrome($request),
            'counts' => ['students' => $tenant->studentProfiles()->count(), 'groups' => $tenant->groups()->count(), 'sessions' => $tenant->classSessions()->count(),
                'assessments' => $tenant->assessments()->count(), 'grades' => AssessmentResult::forTenant($tenant)->count(), 'tasks' => $tenant->tasks()->count()]]);
    }

    public function settings(Request $request)
    {
        $tenant = app(TenantContext::class)->get();
        Gate::authorize('update', $tenant);

        return redirect('/'.$tenant->slug.'/portfolio/settings');
    }

    public function store(WorkspaceRequest $request, ManageWorkspace $action)
    {
        $result = $action->save($request->user(), $request->validated(), null, $request->file('avatar'));

        // Dedicated JSON response: never Inertia props, session/flash, history or persistent frontend storage.
        return response()->json(['workspace' => $this->dto($result['tenant']->load('owner')), 'credentials' => [
            'mobile' => $result['tenant']->owner->mobile, 'username' => $result['tenant']->owner->username, 'password' => $result['password'], 'login_url' => '/'.$result['tenant']->slug.'/login']], 201)
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function update(WorkspaceRequest $request, ManageWorkspace $action, ?Tenant $adminTenant = null)
    {
        $action->save($request->user(), $request->validated(), $adminTenant ?? app(TenantContext::class)->get(), $request->file('avatar'));

        return response()->json(['saved' => true])->header('Cache-Control', 'private, no-store');
    }

    public function lifecycle(WorkspaceLifecycleRequest $request, ManageWorkspace $action, Tenant $adminTenant)
    {
        $action->lifecycle($request->user(), $adminTenant, $request->validated('action'));

        return back(303);
    }

    public function purge(Request $request, Tenant $adminTenant)
    {
        abort_unless($request->user() instanceof PlatformAdmin, 403);
        Gate::authorize('lifecycle', $adminTenant);
        $data = $request->validate(['current_password' => ['required', 'string', 'max:128', new PasswordBytes], 'confirm_slug' => ['required', 'string', 'max:80'], 'confirmed' => ['accepted']],
            ['*.required' => __('workspace.required'), '*.accepted' => __('workspace.required')]);
        app(PurgeWorkspace::class)->run($request->user(), $adminTenant, $data['current_password'], $data['confirm_slug']);

        return redirect('/admin/teachers?status=archived', 303)->with('success', __('workspace.purged'));
    }

    public function avatar(Request $request, ?Tenant $adminTenant = null, ?string $teacherSlug = null)
    {
        $tenant = $adminTenant ?? ($teacherSlug ? app(WorkspaceSlugs::class)->resolve($teacherSlug) : app(TenantContext::class)->get());
        abort_unless($tenant, 404);
        if ($request->routeIs('admin.*')) {
            Gate::authorize('inspect', $tenant);
        } elseif ($request->routeIs('tenant.*')) {
            Gate::authorize('manage', $tenant);
        } else {
            abort_unless($tenant->status->value === 'active' && $tenant->published_at && $tenant->published_at->isPast(), 404);
        }
        $path = $tenant->avatar_path;
        abort_unless($path && str_starts_with($path, 'tenant-avatars/'.$tenant->id.'/') && ! str_contains($path, '..') && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    private function dto(Tenant $tenant): array
    {
        $fields = $tenant->only(['id', 'slug', 'name_ar', 'name_en', 'bio_ar', 'bio_en', 'headline_ar', 'headline_en', 'introduction_ar', 'introduction_en', 'experience_ar', 'experience_en', 'specializations', 'public_grade_levels', 'public_contact_phone', 'public_contact_email', 'public_address_ar', 'public_address_en', 'brand_color', 'default_appearance']);

        return [...$fields, 'status' => $tenant->status->value, 'archived' => $tenant->trashed(), 'published' => (bool) $tenant->published_at,
            'owner' => $tenant->owner?->only(['name_ar', 'name_en', 'mobile', 'username', 'email', 'status']),
            'students_count' => $tenant->student_profiles_count ?? 0, 'groups_count' => $tenant->groups_count ?? 0,
            'team_enabled' => (bool) $tenant->team_enabled, 'community_enabled' => (bool) $tenant->community_enabled, 'study_tools' => StudyTools::enabled($tenant),
            'avatar_url' => $tenant->avatar_path ? '/assets/teachers/'.$tenant->slug.'/avatar' : null];
    }

    private function chrome(Request $request): array
    {
        $admin = $request->routeIs('admin.*');
        $tenant = $admin ? null : app(TenantContext::class)->get();

        return ['admin' => $admin, 'base' => $admin ? '/admin' : '/'.$tenant->slug,
            'avatar_url' => ! $admin && $tenant->avatar_path ? '/'.$tenant->slug.'/settings/avatar' : null,
            'name' => $admin ? ['ar' => 'إدارة المنصة', 'en' => 'Platform administration'] : ['ar' => $tenant->name_ar, 'en' => $tenant->name_en]];
    }
}
