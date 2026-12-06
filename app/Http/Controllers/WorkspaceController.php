<?php

namespace App\Http\Controllers;

use App\Enums\AccountRole;
use App\Enums\AccountStatus;
use App\Models\AssessmentResult;
use App\Models\PlatformActivityLog;
use App\Models\PlatformAdmin;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Support\Identity;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceController
{
    public function dashboard(Request $request): Response
    {
        $tenant = app(TenantContext::class)->get();
        Gate::authorize('manage', $tenant);

        return $this->page($request, 'authWorkspace', [
            'students' => $tenant->studentProfiles()->whereHas('user', fn ($q) => $q->where('status', AccountStatus::Active))
                ->with('user:id,name_ar,name_en')->orderBy('id')->paginate(20)->through(fn ($p) => $this->studentIdentity($p, '/'.$tenant->slug.'/'.$p->slug)),
        ]);
    }

    public function student(Request $request, string $teacherSlug, StudentProfile $studentSlug): Response
    {
        Gate::authorize('view', $studentSlug);

        return $this->page($request, 'authStudent', ['student' => $this->studentIdentity($studentSlug),
            'records' => $this->records($request, $studentSlug)]);
    }

    public function result(Request $request, string $teacherSlug, StudentProfile $studentSlug, AssessmentResult $result): Response
    {
        Gate::authorize('view', $studentSlug);
        Gate::authorize('view', $result);

        return $this->page($request, 'grades', ['student' => $this->studentIdentity($studentSlug),
            'records' => [$this->resultData($result)]]);
    }

    public function admin(Request $request): Response
    {
        Gate::authorize('viewAny', PlatformAdmin::class);

        return $this->page($request, 'superAdmin', ['tenants' => Tenant::orderBy('id')->paginate(20)->through(fn ($t) => [
            'id' => $t->id, 'name' => ['ar' => $t->name_ar, 'en' => $t->name_en], 'url' => '/admin/tenants/'.$t->id,
        ])]);
    }

    public function inspect(Request $request, Tenant $adminTenant): Response
    {
        Gate::authorize('inspect', $adminTenant);

        return $this->page($request, 'students', ['students' => $adminTenant->studentProfiles()->with('user:id,name_ar,name_en')
            ->orderBy('id')->paginate(20)->through(fn ($p) => $this->studentIdentity($p, '/admin/tenants/'.$adminTenant->id.'/students/'.$p->id))]);
    }

    public function adminStudent(Request $request, Tenant $adminTenant, StudentProfile $adminStudent): Response
    {
        Gate::authorize('inspect', $adminTenant);
        abort_unless($adminStudent->tenant_id === $adminTenant->id, 404);
        PlatformActivityLog::create(['actor_admin_id' => $request->user()->id, 'action' => 'student.profile_viewed',
            'subject_type' => 'student_profile', 'subject_id' => $adminStudent->id, 'occurred_at' => now()]);

        return $this->page($request, 'authStudent', ['student' => $this->studentIdentity($adminStudent)]);
    }

    private function records(Request $request, StudentProfile $student): array
    {
        $section = $request->route('section');
        if ($section === 'grades') {
            return $student->assessmentResults()->forTenant($student->tenant_id)
                ->when($request->user()->role === AccountRole::Student, fn ($q) => $q
                    ->whereNotNull('published_at')->where('published_at', '<=', now())
                    ->whereHas('assessment', fn ($a) => $a->whereNotNull('results_published_at')->where('results_published_at', '<=', now())))
                ->whereHas('assessment')
                ->with('assessment')->orderByDesc('graded_at')->limit(50)->get()->map(fn ($r) => $this->resultData($r))->all();
        }
        if ($section === 'attendance') {
            return $student->attendanceRecords()->forTenant($student->tenant_id)->with('classSession')
                ->orderByDesc('marked_at')->limit(50)->get()->map(fn ($r) => [
                    'id' => $r->id, 'title' => ['ar' => $r->classSession->title_ar, 'en' => $r->classSession->title_en],
                    'status' => 'auth'.ucfirst($r->status->value), 'date' => $r->classSession->starts_at->toIso8601String(),
                ])->all();
        }
        if ($section === 'tasks') {
            return $student->taskAssignments()->forTenant($student->tenant_id)->whereNull('revoked_at')
                ->whereHas('task', fn ($q) => $q->where('status', 'published')->where('published_at', '<=', now()))
                ->with('task')->orderByDesc('assigned_at')->limit(50)->get()->map(fn ($r) => [
                    'id' => $r->id, 'title' => ['ar' => $r->task->title_ar, 'en' => $r->task->title_en],
                    'date' => $r->task->due_at?->toIso8601String(),
                ])->all();
        }
        if ($section === 'exams') {
            return $student->assessmentRecipients()->forTenant($student->tenant_id)->whereNull('revoked_at')
                ->whereHas('assessment', fn ($q) => $q->where('mode', 'online')->where('published_at', '<=', now()))
                ->with('assessment')->orderByDesc('assigned_at')->limit(50)->get()->map(fn ($r) => [
                    'id' => $r->id, 'title' => ['ar' => $r->assessment->title_ar, 'en' => $r->assessment->title_en],
                    'date' => $r->assessment->opens_at?->toIso8601String(),
                ])->all();
        }

        return [];
    }

    private function resultData(AssessmentResult $result): array
    {
        return ['id' => $result->id, 'title' => ['ar' => $result->assessment->title_ar, 'en' => $result->assessment->title_en],
            'value' => $result->mark.' / '.$result->assessment->maximum_mark, 'date' => $result->graded_at->toIso8601String()];
    }

    private function studentIdentity(StudentProfile $profile, ?string $url = null): array
    {
        return ['id' => $profile->id, 'name' => ['ar' => $profile->user->name_ar, 'en' => $profile->user->name_en], 'url' => $url];
    }

    private function page(Request $request, string $title, array $data = []): Response
    {
        $base = Identity::base($request);
        $student = $data['student'] ?? null;
        $studentBase = $student && Identity::guard($request) === 'web' ? '/'.$request->route('teacherSlug').'/'.$request->route('studentSlug')->slug : null;

        return Inertia::render('SecureWorkspace', [...$data, 'titleKey' => $title, 'teacher' => Identity::branding($request),
            'logoutUrl' => $base.'/logout', 'passwordUrl' => $base.'/change-password', 'studentBase' => $studentBase]);
    }
}
