<?php

namespace App\Http\Controllers;

use App\Actions\ManageAttendance;
use App\Enums\AccountRole;
use App\Http\Requests\AttendanceRequest;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\StudentCard;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\AcademicPolicy;
use App\Policies\AttendancePolicy;
use App\Support\DirectorySearch;
use App\Support\InstructorAccess;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class AttendanceController
{
    private function tenant(Request $request): Tenant
    {
        return $request->route('adminTenant') ?? app(TenantContext::class)->get();
    }

    private function base(Request $request, Tenant $tenant): string
    {
        return $request->routeIs('admin.*') ? '/admin/tenants/'.$tenant->id : '/'.$tenant->slug;
    }

    private function chrome(Request $request, Tenant $tenant, ?StudentProfile $student = null): array
    {
        $isStudent = $request->user() instanceof User && $request->user()->role === AccountRole::Student;

        return ['admin' => $request->routeIs('admin.*'), 'base' => $request->routeIs('admin.*') ? '/admin' : '/'.$tenant->slug,
            'student_base' => $isStudent ? '/'.$tenant->slug.'/'.$student->slug : null, 'name' => ['ar' => $tenant->name_ar, 'en' => $tenant->name_en]];
    }

    public function index(Request $request)
    {
        $tenant = $this->tenant($request);
        Gate::authorize('manage', [AcademicPolicy::class, $tenant]);
        $filters = $request->validate(['date' => ['nullable', 'date_format:Y-m-d'], 'page' => ['nullable', 'integer', 'min:1']]);
        $query = ClassSession::forTenant($tenant)->with('group')->orderByDesc('starts_at');
        if ($filters['date'] ?? null) {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $filters['date'], $tenant->timezone);
            $query->where('starts_at', '>=', $day->startOfDay()->utc())->where('starts_at', '<', $day->addDay()->startOfDay()->utc());
        }

        return Inertia::render('AttendanceSessions', ['sessions' => $query->paginate(15)->withQueryString()->through(fn ($s) => $this->sessionDto($s, $request, $tenant)),
            'date' => $filters['date'] ?? '', 'base' => $this->base($request, $tenant), 'timezone' => $tenant->timezone, 'management' => $this->chrome($request, $tenant)]);
    }

    public function show(Request $request, ManageAttendance $action)
    {
        $tenant = $this->tenant($request);
        $session = $request->route('attendanceSession');
        Gate::authorize('view', [AttendancePolicy::class, $session]);
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']]);
        $roster = $session->rosterEntries()->forTenant($tenant)->whereHas('studentProfile', fn ($q) => $q->withTrashed())->with([
            'studentProfile' => fn ($q) => $q->withTrashed()->with('user')->withExists(['enrollments as currently_enrolled' => fn ($e) => $e->forTenant($tenant)->where('group_id', $session->group_id)->whereNull('left_at')]),
            'studentProfile.attendanceRecords' => fn ($q) => $q->forTenant($tenant)->where('class_session_id', $session->id)]);
        if ($search = $filters['search'] ?? null) {
            $roster->whereHas('studentProfile.user', fn ($q) => DirectorySearch::text($q, $search, ['name_ar', 'name_en'], ['mobile']));
        }
        $counts = AttendanceRecord::forTenant($tenant)->where('class_session_id', $session->id)->selectRaw('status, COUNT(*) AS aggregate')->groupBy('status')->get()->mapWithKeys(fn ($r) => [$r->status->value => (int) $r->aggregate]);

        return Inertia::render('AttendanceSession', ['session' => $this->sessionDto($session->load('group'), $request, $tenant),
            'roster' => $roster->orderBy('id')->paginate(25)->withQueryString()->through(function ($r) use ($request, $tenant) {
                $s = $r->studentProfile;
                $a = $s->attendanceRecords->first();

                return ['id' => $s->id, 'name' => ['ar' => $s->user->name_ar, 'en' => $s->user->name_en], 'eligible' => ! $r->withdrawn_at && ! $s->trashed() && ! $s->user->trashed() && $s->user->status->value === 'active' && $s->currently_enrolled,
                    'profile_url' => $request->routeIs('admin.*') ? $this->base($request, $tenant).'/students/'.$s->id : '/'.$tenant->slug.'/'.$s->slug,
                    'attendance' => $a ? ['id' => $a->id, 'status' => $a->status->value, 'revision' => $a->revision, 'marked_at' => $a->marked_at->toIso8601String()] : null];
            }), 'search' => $filters['search'] ?? '', 'counts' => $counts, 'report' => $request->route('report') === true,
            'canManage' => Gate::allows('manage', [AttendancePolicy::class, $session]), 'timezone' => $tenant->timezone, 'management' => $this->chrome($request, $tenant)]);
    }

    public function mutate(AttendanceRequest $request, ManageAttendance $action)
    {
        $operation = $request->route('attendanceOperation');
        $session = $request->route('attendanceSession');
        $actor = $request->user();
        $result = match ($operation) {
            'open','close' => $action->window($actor, $session, $operation === 'open'),
            'lookup' => $action->lookup($actor, $session, $request->validated()),
            'confirm' => $action->confirm($actor, $session, $request->validated()),
            'correct' => $action->correct($actor, $session, $request->route('attendanceRecord'), $request->validated()),
            'rotate' => (function () use ($action, $actor, $request) {
                $action->rotate($actor, $request->route('managedStudent'));

                return ['saved' => true];
            })(),
            default => abort(404),
        };
        if ($operation === 'lookup') {
            $s = $result['student'];
            $tenant = $this->tenant($request);
            $profile = $request->routeIs('admin.*') ? $this->base($request, $tenant).'/students/'.$s['id'] : '/'.$tenant->slug.'/'.$s['slug'];
            $result['student']['profile_url'] = $profile;
            $result['student']['photo_url'] = $s['photo'] ? $profile.'/photo' : null;
            unset($result['student']['photo'],$result['student']['slug']);
        }

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    public function history(Request $request)
    {
        $session = $request->route('attendanceSession');
        Gate::authorize('view', [AttendancePolicy::class, $session]);

        $request->validate(['page' => ['nullable', 'integer', 'min:1']]);

        return response()->json(['changes' => $request->route('attendanceRecord')->changes()->forTenant($session->tenant_id)->with(['actorUser:id,name_ar,name_en', 'actorAdmin:id,name_ar,name_en'])->orderByDesc('revision')->paginate(20)->through(function ($c) {
            $actor = $c->actorUser ?? $c->actorAdmin;

            return [...$c->only(['revision', 'kind', 'previous_status', 'status', 'source', 'reason', 'occurred_at']), 'actor' => $actor ? ['ar' => $actor->name_ar, 'en' => $actor->name_en] : null];
        })])->header('Cache-Control', 'private, no-store');
    }

    public function card(Request $request)
    {
        $tenant = $this->tenant($request);
        $student = $request->route('managedStudent') ?? $request->route('studentSlug');
        Gate::authorize('view', $student);
        $card = $student->cards()->forTenant($tenant)->whereNull('revoked_at')->firstOrFail();
        $staff = InstructorAccess::staff($request->user());

        return Inertia::render('StudentCards', ['cards' => [$this->cardDto($student, $card, $tenant, $request)], 'management' => $this->chrome($request, $tenant, $student),
            'staff' => $staff, 'rotateUrl' => $staff ? $this->base($request, $tenant).'/students/'.$student->id.'/card/rotate' : null,
            'canRotate' => $staff && ! $student->trashed() && $student->user->status->value === 'active' && Gate::allows('update', $student), 'pagination' => null]);
    }

    public function groupCards(Request $request)
    {
        $tenant = $this->tenant($request);
        Gate::authorize('manage', [AcademicPolicy::class, $tenant]);
        $group = $request->route('academicGroup');
        Gate::authorize('view', $group);
        $request->validate(['page' => ['nullable', 'integer', 'min:1']]);
        $students = StudentProfile::forTenant($tenant)->whereHas('enrollments', fn ($q) => $q->where('group_id', $group->id)->whereNull('left_at'))->whereHas('user', fn ($q) => $q->whereNull('deleted_at')->where('status', 'active'))
            ->with(['user', 'cards' => fn ($q) => $q->whereNull('revoked_at')])->orderBy('id')->paginate(20)->withQueryString();
        $cards = $students->getCollection()->map(fn ($s) => $this->cardDto($s, $s->cards->firstOrFail(), $tenant, $request));

        return Inertia::render('StudentCards', ['cards' => $cards, 'management' => $this->chrome($request, $tenant), 'staff' => true, 'canRotate' => false, 'rotateUrl' => null, 'pagination' => $students->through(fn ($s) => ['id' => $s->id])]);
    }

    public function navigate(Request $request, string $teacherSlug, string $cardIdentifier)
    {
        $tenant = $this->tenant($request);
        $card = StudentCard::forTenant($tenant)->where('identifier', $cardIdentifier)->whereNull('revoked_at')->whereHas('studentProfile', fn ($q) => $q->whereHas('user', fn ($q) => $q->whereNull('deleted_at')->where('status', 'active')))->with('studentProfile')->firstOrFail();
        Gate::authorize('view', $card->studentProfile);

        return redirect('/'.$tenant->slug.'/'.$card->studentProfile->slug)->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request)
    {
        $session = $request->route('attendanceSession');
        Gate::authorize('view', [AttendancePolicy::class, $session]);
        $locale = app()->getLocale();

        return response()->streamDownload(function () use ($session, $locale) {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [$locale === 'ar' ? 'الطالب' : 'Student', $locale === 'ar' ? 'الحالة' : 'Status', $locale === 'ar' ? 'المصدر' : 'Source', $locale === 'ar' ? 'وقت التسجيل UTC' : 'Recorded at UTC'], ',', '"', '');
            $rows = $session->rosterEntries()->forTenant($session->tenant_id)->whereHas('studentProfile', fn ($q) => $q->withTrashed())->with(['studentProfile' => fn ($q) => $q->withTrashed()->with('user'), 'studentProfile.attendanceRecords' => fn ($q) => $q->forTenant($session->tenant_id)->where('class_session_id', $session->id)]);
            $rows->chunkById(200, function ($rows) use ($out, $locale) {
                foreach ($rows as $r) {
                    $s = $r->studentProfile;
                    $a = $s->attendanceRecords->first();
                    $name = $locale === 'ar' ? $s->user->name_ar : $s->user->name_en;
                    if (preg_match('/^[\s]*[=+\-@]/u', $name)) {
                        $name = "'".$name;
                    }
                    fputcsv($out, [$name, $a ? __('attendance.status_'.$a->status->value) : __('attendance.unmarked'), $a ? __('attendance.source_'.$a->source) : '', $a?->marked_at->format('Y-m-d H:i:s') ?? ''], ',', '"', '');
                }
            });
            fclose($out);
        }, 'attendance-'.$session->id.'.csv', ['Cache-Control' => 'private, no-store', 'Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function cardDto(StudentProfile $student, StudentCard $card, Tenant $tenant, Request $request): array
    {
        $profile = $request->routeIs('admin.*') ? $this->base($request, $tenant).'/students/'.$student->id : '/'.$tenant->slug.'/'.$student->slug;

        return ['name' => ['ar' => $student->user->name_ar, 'en' => $student->user->name_en], 'workspace' => ['ar' => $tenant->name_ar, 'en' => $tenant->name_en],
            'qr_url' => rtrim(config('app.url'), '/').'/'.$tenant->slug.'/qr/'.$card->identifier, 'profile_url' => $profile, 'photo_url' => $student->photo_path ? $profile.'/photo' : null,
            'identifier' => $card->identifier, 'active' => ! $student->trashed() && ! $student->user->trashed() && $student->user->status->value === 'active'];
    }

    private function sessionDto(ClassSession $session, Request $request, Tenant $tenant): array
    {
        return ['id' => $session->id, 'title' => ['ar' => $session->title_ar, 'en' => $session->title_en], 'group' => ['ar' => $session->group->name_ar, 'en' => $session->group->name_en],
            'starts_at' => $session->starts_at->toIso8601String(), 'ends_at' => $session->ends_at->toIso8601String(), 'status' => $session->status, 'location' => $session->location,
            'open' => app(ManageAttendance::class)->active($session), 'closes_at' => $session->attendance_closes_at?->toIso8601String(),
            'url' => $this->base($request, $tenant).'/attendance/'.$session->id];
    }
}
