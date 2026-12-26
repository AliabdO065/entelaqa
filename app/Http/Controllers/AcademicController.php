<?php

namespace App\Http\Controllers;

use App\Actions\ManageAcademics;
use App\Http\Requests\AcademicRequest;
use App\Models\ClassSession;
use App\Models\Group;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Policies\AcademicPolicy;
use App\Rules\MeetingUrl;
use App\Support\AcademicStructure;
use App\Support\DirectorySearch;
use App\Support\InstructorAccess;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class AcademicController
{
    public function tenant(Request $request): Tenant
    {
        return $request->route('adminTenant') ?? app(TenantContext::class)->get();
    }

    private function staff(Request $request): bool
    {
        return InstructorAccess::staff($request->user());
    }

    private function base(Request $request, Tenant $tenant): string
    {
        return $request->routeIs('admin.*') ? '/admin/tenants/'.$tenant->id : '/'.$tenant->slug;
    }

    private function chrome(Request $request, Tenant $tenant): array
    {
        return ['admin' => $request->routeIs('admin.*'), 'base' => $request->routeIs('admin.*') ? '/admin' : '/'.$tenant->slug,
            'student_base' => ! $this->staff($request) ? '/'.$tenant->slug.'/'.$request->user()->studentProfile->slug : null,
            'name' => ['ar' => $tenant->name_ar, 'en' => $tenant->name_en]];
    }

    public function index(Request $request)
    {
        $tenant = $this->tenant($request);
        Gate::authorize('inspect', [AcademicPolicy::class, $tenant]);
        $staff = $this->staff($request);
        $section = $request->route('academicSection') ?? $request->route('section', 'groups');
        abort_unless($staff || ! in_array($section, ['catalog', 'builder'], true), 404);
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'archived' => ['nullable', 'in:1'], 'kind' => ['nullable', 'in:school_years,terms,grade_levels,subjects'],
            'month' => ['nullable', 'date_format:Y-m'], 'day' => ['nullable', 'date_format:Y-m-d'], 'view' => ['nullable', 'in:calendar,list'], 'page' => ['nullable', 'integer', 'min:1']]);
        // Catalog tabs follow the workspace structure: a switched-off layer is not listed.
        $structure = AcademicStructure::for($tenant);
        $kinds = array_values(array_filter(AcademicStructure::OPTIONAL, fn ($layer) => $structure['layers'][$layer]['on']));
        $kind = in_array($filters['kind'] ?? null, $kinds, true) ? $filters['kind'] : ($kinds[0] ?? 'grade_levels');
        $calendar = [];
        $month = CarbonImmutable::createFromFormat('!Y-m-d', ($filters['month'] ?? now($tenant->timezone)->format('Y-m')).'-01', $tenant->timezone);
        if ($section === 'builder' || ($section === 'catalog' && ! $kinds)) {
            $records = new LengthAwarePaginator([], 0, 12);
        } elseif ($section === 'catalog') {
            $class = ManageAcademics::DEFINITIONS[$kind];
            $query = $class::forTenant($tenant)->when($filters['archived'] ?? false, fn ($q) => $q->onlyTrashed());
            if ($search = $filters['search'] ?? null) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($q) => $q->where('name_ar', 'like', $like)->orWhere('name_en', 'like', $like));
            }
            $records = $query->orderByDesc('id')->paginate(12)->withQueryString()->through(fn ($row) => ['id' => $row->id, ...$row->only(['name_ar', 'name_en', 'code', 'position', 'school_year_id']),
                'starts_on' => $row->starts_on?->format('Y-m-d'), 'ends_on' => $row->ends_on?->format('Y-m-d'), 'archived' => $row->trashed()]);
        } elseif ($section === 'groups') {
            $query = $this->groups($request, $tenant)->with(['subject', 'gradeLevel', 'schoolYear', 'term', 'teacher'])->withCount(['enrollments as enrolled_count' => fn ($q) => $q->whereNull('left_at')->whereHas('studentProfile')]);
            if ($staff && ($filters['archived'] ?? false)) {
                $query->onlyTrashed();
            }
            if ($search = $filters['search'] ?? null) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($q) => $q->where('name_ar', 'like', $like)->orWhere('name_en', 'like', $like));
            }
            $records = $query->orderByDesc('id')->paginate(12)->withQueryString()->through(fn ($g) => $this->groupDto($g, $request, $tenant));
        } else {
            $query = $this->sessions($request, $tenant)->with('group')->where('starts_at', '>=', $month->utc())->where('starts_at', '<', $month->addMonth()->utc());
            $list = clone $query;
            if ($filters['day'] ?? null) {
                $day = CarbonImmutable::createFromFormat('!Y-m-d', $filters['day'], $tenant->timezone);
                $list->where('starts_at', '>=', $day->startOfDay()->utc())->where('starts_at', '<', $day->addDay()->startOfDay()->utc());
            }
            $records = $list->orderBy('starts_at')->paginate(15)->withQueryString()->through(fn ($s) => $this->sessionDto($s));
            // One bounded aggregate query; PHP supplies UTC day boundaries, including DST.
            $parts = $bindings = [];
            for ($d = 1; $d <= $month->daysInMonth; $d++) {
                $day = $month->setDay($d)->startOfDay();
                $parts[] = 'SUM(CASE WHEN starts_at >= ? AND starts_at < ? THEN 1 ELSE 0 END) AS day_'.$d;
                $bindings[] = $day->utc();
                $bindings[] = $day->addDay()->startOfDay()->utc();
            }
            $totals = (clone $query)->toBase()->selectRaw(implode(', ', $parts), $bindings)->first();
            for ($d = 1; $d <= $month->daysInMonth; $d++) {
                $calendar[] = ['date' => $month->setDay($d)->format('Y-m-d'), 'count' => (int) ($totals->{'day_'.$d} ?? 0)];
            }
        }

        return Inertia::render('AcademicOrganization', ['section' => $section, 'kind' => $kind, 'records' => $records, 'calendar' => $calendar,
            'workspace' => ['id' => $tenant->id, 'name' => ['ar' => $tenant->name_ar, 'en' => $tenant->name_en]],
            'filters' => [...$filters, 'month' => $month->format('Y-m')], 'options' => $staff ? $this->options($tenant) : null,
            'staff' => $staff, 'canManage' => (! in_array($section, ['catalog', 'builder'], true) || ! InstructorAccess::actor()) && Gate::allows('manage', [AcademicPolicy::class, $tenant]),
            'canSchedule' => ! InstructorAccess::actor() && Gate::allows('manage', [AcademicPolicy::class, $tenant]), 'timezone' => $tenant->timezone,
            'kinds' => $kinds, 'structure' => $structure,
            'presets' => $section === 'builder' ? collect(array_keys(AcademicStructure::PRESETS))->mapWithKeys(fn ($name) => [$name => AcademicStructure::preset($name)])->all() : null,
            'base' => $this->base($request, $tenant), 'management' => $this->chrome($request, $tenant)]);
    }

    public function show(Request $request)
    {
        $tenant = $this->tenant($request);
        $group = $request->route('academicGroup');
        Gate::authorize('view', $group);
        $staff = $this->staff($request);
        $request->validate(['student_search' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1'], 'student_page' => ['nullable', 'integer', 'min:1'], 'schedule_page' => ['nullable', 'integer', 'min:1'], 'lesson_page' => ['nullable', 'integer', 'min:1']]);
        $group->load(['subject', 'gradeLevel', 'schoolYear', 'term', 'teacher']);
        $group->loadCount(['enrollments as enrolled_count' => fn ($q) => $q->whereNull('left_at')->whereHas('studentProfile')]);
        $roster = $staff ? $group->enrollments()->forTenant($tenant)->whereNull('left_at')->whereHas('studentProfile')->with('studentProfile.user')->orderBy('id')->paginate(15)->withQueryString()
            ->through(fn ($e) => ['id' => $e->student_profile_id, 'name' => ['ar' => $e->studentProfile->user->name_ar, 'en' => $e->studentProfile->user->name_en],
                'url' => $request->routeIs('admin.*') ? $this->base($request, $tenant).'/students/'.$e->student_profile_id : '/'.$tenant->slug.'/'.$e->studentProfile->slug]) : null;
        $students = null;
        if ($staff) {
            $query = StudentProfile::forTenant($tenant)->whereHas('user', fn ($q) => $q->whereNull('deleted_at'))->with('user')->whereDoesntHave('enrollments', fn ($q) => $q->where('group_id', $group->id)->whereNull('left_at'));
            if ($search = $request->input('student_search')) {
                $query->whereHas('user', fn ($q) => DirectorySearch::text($q, $search, ['name_ar', 'name_en'], ['mobile']));
            }
            $students = $query->orderBy('id')->paginate(10, ['*'], 'student_page')->withQueryString()->through(fn ($s) => ['id' => $s->id, 'name' => ['ar' => $s->user->name_ar, 'en' => $s->user->name_en]]);
        }

        return Inertia::render('AcademicGroup', ['group' => $this->groupDto($group, $request, $tenant), 'roster' => $roster, 'students' => $students,
            'studentSearch' => $request->input('student_search', ''), 'schedules' => $group->schedules()->forTenant($tenant)->orderBy('weekday')->paginate(10, ['*'], 'schedule_page')->withQueryString()->through(fn ($r) => $r->only(['id', 'weekday', 'local_start', 'local_end', 'timezone', 'location', 'topic_ar', 'topic_en']) + ($staff ? ['meeting_url' => $r->meeting_url] : []) + ['effective_from' => $r->effective_from->format('Y-m-d'), 'effective_until' => $r->effective_until->format('Y-m-d')]),
            'lessons' => $this->sessions($request, $tenant)->where('group_id', $group->id)->with('group')->orderBy('starts_at')->paginate(10, ['*'], 'lesson_page')->withQueryString()->through(fn ($s) => $this->sessionDto($s)),
            'staff' => $staff, 'canManage' => Gate::allows('manage', [AcademicPolicy::class, $tenant]) && ! $group->trashed(),
            'canSchedule' => ! InstructorAccess::actor() && Gate::allows('manage', [AcademicPolicy::class, $tenant]) && ! $group->trashed(), 'options' => $staff ? $this->options($tenant) : null,
            'timezone' => $tenant->timezone, 'base' => $this->base($request, $tenant), 'management' => $this->chrome($request, $tenant)]);
    }

    public function mutate(AcademicRequest $request, ManageAcademics $action)
    {
        $record = $request->route('academicDefinition') ?? $request->route('academicSchedule') ?? $request->route('academicSession') ?? $request->route('academicGroup');
        $operation = $request->route('academicOperation', 'definition');
        $result = $action->run($request->user(), $request->tenant(), $operation, $request->validated(), $record, $request->route('definitionType'));

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    private function groups(Request $request, Tenant $tenant)
    {
        return Group::forTenant($tenant)->when(! $this->staff($request), fn ($q) => $q->where('status', 'active')->whereHas('enrollments', fn ($q) => $q->whereNull('left_at')->whereHas('studentProfile', fn ($q) => $q->where('user_id', $request->user()->id))));
    }

    public function join(Request $request)
    {
        $tenant = $this->tenant($request);
        Gate::authorize('inspect', [AcademicPolicy::class, $tenant]);
        $session = $this->sessions($request, $tenant)->whereKey($request->route('meetingSession'))->where('status', 'scheduled')->firstOrFail();
        abort_unless(MeetingUrl::valid($session->meeting_url), 404);

        return redirect()->away($session->meeting_url)->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    private function sessions(Request $request, Tenant $tenant)
    {
        return ClassSession::forTenant($tenant)->when(! $this->staff($request), fn ($q) => $q->whereHas('group', fn ($q) => $q->whereNull('deleted_at')->where('status', 'active')->whereHas('enrollments', fn ($q) => $q->whereNull('left_at')->whereHas('studentProfile', fn ($q) => $q->where('user_id', $request->user()->id))))
            ->whereHas('rosterEntries', fn ($q) => $q->whereNull('withdrawn_at')->whereHas('studentProfile', fn ($q) => $q->where('user_id', $request->user()->id))));
    }

    private function groupDto(Group $group, Request $request, Tenant $tenant): array
    {
        $layers = AcademicStructure::for($tenant)['layers'];
        $on = fn (string $layer) => $layers[$layer]['on'];

        return ['id' => $group->id, ...$group->only(['name_ar', 'name_en', 'description_ar', 'description_en', 'school_year_id', 'term_id', 'subject_id', 'grade_level_id', 'teacher_id', 'capacity', 'location', 'status']),
            'archived' => $group->trashed(), 'count' => $group->enrolled_count ?? 0, 'url' => $this->base($request, $tenant).'/groups/'.$group->id,
            // Names of switched-off layers are hidden; they only hold the hidden default record.
            'subject' => $on('subjects') ? $this->name($group->subject) : null, 'grade_level' => $on('grade_levels') ? $this->name($group->gradeLevel) : null,
            'school_year' => $on('school_years') ? $this->name($group->schoolYear) : null, 'term' => $on('terms') ? $this->name($group->term) : null, 'teacher' => $this->name($group->teacher),
            'private' => $group->private_student_profile_id !== null];
    }

    private function sessionDto(ClassSession $session): array
    {
        return ['id' => $session->id, 'group_id' => $session->group_id, 'group' => $this->name($session->group), 'title_ar' => $session->title_ar, 'title_en' => $session->title_en,
            'starts_at' => $session->starts_at->toIso8601String(), 'ends_at' => $session->ends_at->toIso8601String(), 'timezone' => $session->timezone, 'location' => $session->location, 'status' => $session->status,
            'attendance_url' => (request()->routeIs('admin.*') ? '/admin/tenants/'.$session->tenant_id : '/'.app(TenantContext::class)->get()->slug).'/attendance/'.$session->id,
            'cancel_reason' => $session->cancel_reason,
            ...($this->staff(request()) ? ['meeting_url' => $session->meeting_url] : []),
            'join_url' => $session->status === 'scheduled' && $session->meeting_url ? (request()->routeIs('admin.*') ? '/admin/tenants/'.$session->tenant_id : '/'.app(TenantContext::class)->get()->slug).'/sessions/'.$session->id.'/join' : null];
    }

    private function name(mixed $record): ?array
    {
        return $record ? ['ar' => $record->name_ar, 'en' => $record->name_en] : null;
    }

    private function options(Tenant $tenant): array
    {
        $options = [];
        foreach (ManageAcademics::DEFINITIONS as $key => $class) {
            $options[$key] = $class::forTenant($tenant)->orderBy('id')->get()->map(fn ($r) => ['id' => $r->id, 'name' => $this->name($r), ...$r->only(['school_year_id']),
                'starts_on' => $r->starts_on?->format('Y-m-d'), 'ends_on' => $r->ends_on?->format('Y-m-d')]);
        }
        $options['teachers'] = $tenant->users()->withTrashed()->whereIn('role', ['owner', 'instructor'])->when(InstructorAccess::actor(), fn ($q, $actor) => $q->whereKey($actor->id))
            ->where(fn ($q) => $q->where(fn ($active) => $active->where('status', 'active')->whereNull('deleted_at'))->orWhere('id', request()->route('academicGroup')?->teacher_id ?? 0))
            ->get()->map(fn ($r) => ['id' => $r->id, 'name' => $this->name($r)]);
        $options['groups'] = $tenant->groups()->where('status', 'active')->get(['id', 'name_ar', 'name_en'])->map(fn ($r) => ['id' => $r->id, 'name' => $this->name($r)]);

        return $options;
    }
}
