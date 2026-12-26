<?php

namespace App\Providers;

use App\Actions\ManageAcademics;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\CommunityPost;
use App\Models\ContactLead;
use App\Models\Group;
use App\Models\GroupSchedule;
use App\Models\PlatformContactLead;
use App\Models\StudentProfile;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\Tenant;
use App\Policies\AcademicPolicy;
use App\Policies\AccountPolicy;
use App\Policies\AttendancePolicy;
use App\Policies\ContactLeadPolicy;
use App\Policies\FinancePolicy;
use App\Policies\LearningResourcePolicy;
use App\Policies\SalaryPolicy;
use App\Policies\StudentReportPolicy;
use App\Policies\TeamPolicy;
use App\Support\ReservedSlugs;
use App\Support\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
    }

    public function boot(): void
    {
        Gate::policy(TeamPolicy::class, TeamPolicy::class);
        Route::bind('communityPost', fn (string $id) => CommunityPost::forTenant(request()->route('adminTenant') ?? app(TenantContext::class)->get())->whereKey($id)->firstOrFail());
        Route::bind('engagementSubmission', fn (string $id) => request()->route('communityPost')->submissions()->where('tenant_id', request()->route('communityPost')->tenant_id)->whereKey($id)->firstOrFail());
        Gate::policy(PlatformContactLead::class, ContactLeadPolicy::class);
        Route::bind('inquiry', function (string $id) {
            $tenant = request()->route('adminTenant') ?? (request()->routeIs('admin.*') ? null : app(TenantContext::class)->get());

            return $tenant ? ContactLead::forTenant($tenant)->whereKey($id)->firstOrFail() : PlatformContactLead::whereKey($id)->firstOrFail();
        });
        RateLimiter::for('public-inquiries', fn (Request $r) => [Limit::perMinute(5)->by('inquiry-minute:'.hash('sha256', $r->ip())), Limit::perHour(30)->by('inquiry-hour:'.hash('sha256', $r->ip()))]);
        Route::bind('managedTask', fn (string $id) => Task::forTenant(request()->route('adminTenant') ?? app(TenantContext::class)->get())->whereKey($id)->firstOrFail());
        Route::bind('taskAssignment', fn (string $id) => TaskAssignment::forTenant(request()->route('adminTenant') ?? app(TenantContext::class)->get())->where('task_id', request()->route('managedTask')->id)->whereKey($id)->firstOrFail());
        Route::bind('assessment', fn (string $id) => Assessment::forTenant(request()->route('adminTenant') ?? app(TenantContext::class)->get())->whereKey($id)->firstOrFail());
        Route::bind('examAttempt', fn (string $id) => AssessmentAttempt::forTenant(request()->route('adminTenant') ?? app(TenantContext::class)->get())->where('assessment_id', request()->route('assessment')->id)->whereKey($id)->firstOrFail());
        Gate::policy(StudentReportPolicy::class, StudentReportPolicy::class);
        Gate::policy(SalaryPolicy::class, SalaryPolicy::class);
        Gate::policy(AccountPolicy::class, AccountPolicy::class);
        Gate::policy(AttendancePolicy::class, AttendancePolicy::class);
        Route::bind('attendanceSession', fn (string $id) => ClassSession::forTenant(request()->route('adminTenant') ?? app(TenantContext::class)->get())->whereKey($id)->firstOrFail());
        Route::bind('attendanceRecord', fn (string $id) => AttendanceRecord::forTenant(request()->route('adminTenant') ?? app(TenantContext::class)->get())->where('class_session_id', request()->route('attendanceSession')->id)->whereKey($id)->firstOrFail());
        Gate::policy(AcademicPolicy::class, AcademicPolicy::class);
        Gate::policy(LearningResourcePolicy::class, LearningResourcePolicy::class);
        Gate::policy(FinancePolicy::class, FinancePolicy::class);
        Route::bind('academicGroup', fn (string $id) => Group::withTrashed()->forTenant(request()->route('adminTenant') ?? app(TenantContext::class)->get())->whereKey($id)->firstOrFail());
        Route::bind('academicSchedule', fn (string $id) => GroupSchedule::withTrashed()->forTenant(request()->route('adminTenant') ?? app(TenantContext::class)->get())->where('group_id', request()->route('academicGroup')->id)->whereKey($id)->firstOrFail());
        Route::bind('academicSession', fn (string $id) => ClassSession::forTenant(request()->route('adminTenant') ?? app(TenantContext::class)->get())->whereKey($id)->firstOrFail());
        Route::bind('academicDefinition', function (string $id) {
            $class = ManageAcademics::DEFINITIONS[request()->route('definitionType')] ?? abort(404);

            return $class::withTrashed()->forTenant(request()->route('adminTenant') ?? app(TenantContext::class)->get())->whereKey($id)->firstOrFail();
        });
        RateLimiter::for('login-ip', fn (Request $request) => Limit::perMinute(30)->by('login-ip:'.$request->ip()));
        Route::bind('studentSlug', function (string $slug): StudentProfile {
            abort_unless(ReservedSlugs::valid($slug), 404);

            $student = StudentProfile::withTrashed()->forTenant(app(TenantContext::class)->get())->whereNull('purged_at')->whereHas('slugs', fn ($q) => $q->where('slug', $slug))->firstOrFail();
            Gate::authorize('view', $student);

            return $student;
        });
        Route::bind('result', function (string $id) {
            $student = request()->route('studentSlug');
            Gate::authorize('view', $student);

            return $student->assessmentResults()->forTenant(app(TenantContext::class)->get())->whereKey($id)->firstOrFail();
        });
        Route::bind('adminTenant', fn (string $id) => Tenant::withTrashed()->whereKey($id)->firstOrFail());
        Route::bind('adminStudent', fn (string $id) => StudentProfile::forTenant(request()->route('adminTenant'))->whereKey($id)->firstOrFail());
        Route::bind('managedStudent', fn (string $id) => StudentProfile::withTrashed()->forTenant(request()->route('adminTenant') ?? app(TenantContext::class)->get())->whereNull('purged_at')->whereKey($id)->firstOrFail());
    }
}
