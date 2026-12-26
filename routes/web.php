<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\FrontendController;
use App\Http\Controllers\InquiryController;
use App\Http\Controllers\PortfolioController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SiteSettingController;
use App\Http\Controllers\StudentManagementController;
use App\Http\Controllers\StudyController;
use App\Http\Controllers\TeacherManagementController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Controllers\WorkspaceDelegateController;
use App\Http\Controllers\WorkspacePermissionController;
use App\Support\ReservedSlugs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', [FrontendController::class, 'marketing'])->name('home');
Route::get('login', function (Request $request) {
    $user = Auth::guard('web')->user();

    return redirect($user ? '/'.$user->tenant->slug.'/login' : '/admin/login')->header('Cache-Control', 'private, no-store');
});
Route::get('dashboard', fn () => redirect('/login')->header('Cache-Control', 'private, no-store'));
Route::get('@{handle}', [PortfolioController::class, 'show'])->where('handle', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('portfolio.short');
Route::post('contact', [InquiryController::class, 'store'])->middleware('throttle:public-inquiries')->name('public.contact');
Route::get('assets/platform/photo', [SiteSettingController::class, 'photo'])->name('public.site.photo');
Route::prefix('demo')->name('demo.')->group(function (): void {
    Route::get('/admin/students/{studentId}', [FrontendController::class, 'studentProfile'])->name('admin.student');
    Route::get('/dashboard/students/{studentId}', [FrontendController::class, 'studentProfile'])->name('teacher.student');
    Route::get('/student/profile', [FrontendController::class, 'ownProfile'])->name('student.profile');
    Route::get('/admin/{section?}', [FrontendController::class, 'admin'])->name('admin');
    Route::get('/exams/{mode}', [FrontendController::class, 'exam'])->name('exam');
    Route::get('/states/{state?}', [FrontendController::class, 'states'])->name('states');
    Route::get('/dashboard/{section?}', [FrontendController::class, 'dashboard'])->name('dashboard');
    Route::get('/student', [FrontendController::class, 'student'])->name('student');
    Route::get('/components', [FrontendController::class, 'components'])->name('components');
});

Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::middleware('identity:admin,guest')->group(function (): void {
        Route::get('login', [SessionController::class, 'create'])->name('login');
        Route::post('login', [SessionController::class, 'store'])->middleware('throttle:login-ip')->name('login.store');
    });
    Route::middleware('identity:admin')->group(function (): void {
        Route::get('dashboard', fn () => redirect('/admin'));
        Route::get('contact', [InquiryController::class, 'index'])->name('contact.index');
        Route::post('contact/{inquiry}', [InquiryController::class, 'update'])->whereNumber('inquiry')->middleware('throttle:60,1')->name('contact.update');
        Route::get('settings', [SiteSettingController::class, 'edit'])->name('settings');
        Route::post('settings', [SiteSettingController::class, 'update'])->middleware('throttle:30,1');
        require __DIR__.'/finance.php';
        Route::prefix('tenants/{adminTenant}')->whereNumber('adminTenant')->group(function (): void {
            Route::get('contact', [InquiryController::class, 'index']);
            Route::post('contact/{inquiry}', [InquiryController::class, 'update'])->whereNumber('inquiry')->middleware('throttle:60,1');
            require __DIR__.'/team.php';
            require __DIR__.'/academics.php';
            require __DIR__.'/community.php';
            require __DIR__.'/salaries.php';
            require __DIR__.'/student-reports.php';
            require __DIR__.'/learning-resources.php';
            require __DIR__.'/finance.php';
        });
        Route::get('/', [TeacherManagementController::class, 'index'])->name('index');
        Route::get('teachers', [TeacherManagementController::class, 'index'])->name('teachers.index');
        Route::get('students', [StudentManagementController::class, 'index'])->name('students.index');
        Route::get('tenants/{adminTenant}/students/{managedStudent}/card', [AttendanceController::class, 'card'])->whereNumber(['adminTenant', 'managedStudent']);
        Route::prefix('tenants/{adminTenant}/students')->whereNumber('adminTenant')->group(function (): void {
            Route::get('/', [StudentManagementController::class, 'index'])->name('tenant.students.index');
            Route::post('/', [StudentManagementController::class, 'store'])->middleware('throttle:30,1');
            Route::post('bulk', [StudentManagementController::class, 'operation'])->middleware('throttle:10,1');
            Route::post('import/{operation}', [StudentManagementController::class, 'import'])->where('operation', 'preview|confirm')->middleware('throttle:10,1');
            Route::patch('{managedStudent}', [StudentManagementController::class, 'update'])->whereNumber('managedStudent');
            Route::post('{managedStudent}/operation', [StudentManagementController::class, 'operation'])->whereNumber('managedStudent')->middleware('throttle:10,1');
            Route::get('{managedStudent}/photo', [StudentManagementController::class, 'photo'])->whereNumber('managedStudent');
            Route::get('{managedStudent}/{section?}', [StudentManagementController::class, 'show'])->whereNumber('managedStudent')->where('section', 'overview|grades|exams|attendance|schedule|tasks|account');
        });
        Route::get('managers', [WorkspaceDelegateController::class, 'page'])->name('managers.index');
        Route::get('permissions', [WorkspacePermissionController::class, 'index'])->name('permissions.index');
        Route::post('tenants/{adminTenant}/permissions', [WorkspacePermissionController::class, 'update'])->whereNumber('adminTenant')->middleware('throttle:30,1')->name('tenants.permissions');
        Route::get('tenants/{adminTenant}/delegates', [WorkspaceDelegateController::class, 'index'])->whereNumber('adminTenant');
        Route::post('tenants/{adminTenant}/delegates', [WorkspaceDelegateController::class, 'mutate'])->whereNumber('adminTenant')->middleware('throttle:20,1');
        Route::post('tenants/{adminTenant}/delegates/{delegateMember}/{delegateOperation}', [WorkspaceDelegateController::class, 'mutate'])->whereNumber(['adminTenant', 'delegateMember'])->where('delegateOperation', 'update|suspend|reactivate|archive|reset')->middleware('throttle:20,1');
        Route::get('tenants', [TeacherManagementController::class, 'index'])->name('tenants.index');
        Route::post('tenants', [TeacherManagementController::class, 'store'])->middleware('throttle:20,1')->name('tenants.store');
        Route::post('logout', [SessionController::class, 'destroy'])->name('logout');
        Route::get('change-password', [SessionController::class, 'edit'])->name('password.edit');
        Route::put('change-password', [SessionController::class, 'update'])->middleware('throttle:10,1')->name('password.update');
        Route::get('tenants/{adminTenant}', [TeacherManagementController::class, 'show'])->whereNumber('adminTenant')->name('tenants.show');
        Route::patch('tenants/{adminTenant}', [TeacherManagementController::class, 'update'])->whereNumber('adminTenant')->name('tenants.update');
        Route::post('tenants/{adminTenant}/lifecycle', [TeacherManagementController::class, 'lifecycle'])->whereNumber('adminTenant')->name('tenants.lifecycle');
        Route::delete('tenants/{adminTenant}', [TeacherManagementController::class, 'lifecycle'])->defaults('operation', 'archive')->whereNumber('adminTenant')->name('tenants.archive');
        Route::post('tenants/{adminTenant}/purge', [TeacherManagementController::class, 'purge'])->whereNumber('adminTenant')->middleware('throttle:5,1')->name('tenants.purge');
        Route::post('tenants/{adminTenant}/restore', [TeacherManagementController::class, 'lifecycle'])->defaults('operation', 'restore')->whereNumber('adminTenant')->name('tenants.restore');
        Route::get('tenants/{adminTenant}/avatar', [TeacherManagementController::class, 'avatar'])->whereNumber('adminTenant')->name('tenants.avatar');
        Route::get('tenants/{adminTenant}/manage/{section}', [TeacherManagementController::class, 'show'])->whereNumber('adminTenant')->where('section', 'students|groups|sessions|assessments|grades|tasks')->name('tenants.manage');
    });
});

$teacherSlugPattern = '(?!(?:'.implode('|', ReservedSlugs::ALL).')(?=/|$))[a-z0-9]+(?:-[a-z0-9]+)*';
Route::get('p/{handle}', [PortfolioController::class, 'show'])->where('handle', '[a-z0-9]+(?:-[a-z0-9]+)*');
Route::get('p/{handle}/image', [PortfolioController::class, 'image'])->where('handle', '[a-z0-9]+(?:-[a-z0-9]+)*');
Route::get('p/{handle}/team/{teamIndex}/image', [PortfolioController::class, 'image'])->where('handle', '[a-z0-9]+(?:-[a-z0-9]+)*')->where('teamIndex', '[0-7]');
Route::post('{teacherSlug}/contact', [InquiryController::class, 'store'])->where('teacherSlug', $teacherSlugPattern)->middleware('throttle:public-inquiries')->name('public.teacher.contact');
Route::prefix('{teacherSlug}')->where(['teacherSlug' => $teacherSlugPattern])->name('tenant.')->group(function () use ($teacherSlugPattern): void {
    Route::middleware('identity:tenant,guest')->group(function (): void {
        Route::get('admin', [SessionController::class, 'create'])->name('entry');
        Route::get('login', [SessionController::class, 'create'])->name('login');
        Route::post('login', [SessionController::class, 'store'])->middleware('throttle:login-ip')->name('login.store');
    });
    Route::middleware('identity:tenant')->scopeBindings()->group(function () use ($teacherSlugPattern): void {
        Route::get('teachers', [TeamController::class, 'index'])->name('team.index');
        Route::post('teachers/settings', [TeamController::class, 'mutate'])->defaults('teamOperation', 'settings')->middleware('throttle:20,1');
        Route::post('teachers/assign', [TeamController::class, 'mutate'])->defaults('teamOperation', 'assign')->middleware('throttle:30,1');
        Route::post('teachers', [TeamController::class, 'mutate'])->defaults('teamOperation', 'store')->middleware('throttle:20,1');
        Route::post('teachers/{teamMember}/{teamOperation}', [TeamController::class, 'mutate'])->whereNumber('teamMember')->where('teamOperation', 'update|suspend|reactivate|archive|restore|reset')->middleware('throttle:20,1');
        // Platform-granted module permissions (2026-12-26). Each group 404s for a workspace without the module.
        Route::middleware('module:finance')->group(function (): void {
            require __DIR__.'/salaries.php';
            require __DIR__.'/finance.php';
        });
        Route::middleware('module:progress')->group(fn () => require __DIR__.'/student-reports.php');
        Route::middleware('module:library')->group(function (): void {
            require __DIR__.'/learning-resources.php';
            Route::get('portfolio/settings', [PortfolioController::class, 'edit']);
            Route::post('portfolio/settings', [PortfolioController::class, 'update'])->middleware('throttle:20,1');
            Route::get('portfolio/image', [PortfolioController::class, 'image']);
            Route::get('portfolio/team/{teamIndex}/image', [PortfolioController::class, 'image'])->where('teamIndex', '[0-7]');
            Route::get('contact', [InquiryController::class, 'index']);
            Route::post('contact/{inquiry}', [InquiryController::class, 'update'])->whereNumber('inquiry')->middleware('throttle:60,1');
        });
        require __DIR__.'/academics.php';
        require __DIR__.'/community.php';
        Route::post('logout', [SessionController::class, 'destroy'])->name('logout');
        Route::get('change-password', [SessionController::class, 'edit'])->name('password.edit');
        Route::put('change-password', [SessionController::class, 'update'])->middleware('throttle:10,1')->name('password.update');
        Route::get('dashboard', [TeacherManagementController::class, 'dashboard'])->name('dashboard');
        Route::get('students', [StudentManagementController::class, 'index'])->name('students.index');
        Route::post('students', [StudentManagementController::class, 'store'])->middleware('throttle:30,1');
        Route::post('students/bulk', [StudentManagementController::class, 'operation'])->middleware('throttle:10,1');
        Route::post('students/import/{operation}', [StudentManagementController::class, 'import'])->where('operation', 'preview|confirm')->middleware('throttle:10,1');
        Route::patch('students/{managedStudent}', [StudentManagementController::class, 'update'])->whereNumber('managedStudent');
        Route::post('students/{managedStudent}/operation', [StudentManagementController::class, 'operation'])->whereNumber('managedStudent')->middleware('throttle:10,1');
        Route::get('settings', [TeacherManagementController::class, 'settings'])->name('settings');
        Route::patch('settings', [TeacherManagementController::class, 'update'])->name('settings.update');
        Route::get('settings/avatar', [TeacherManagementController::class, 'avatar'])->name('settings.avatar');
        Route::get('study/{studyTab?}', [StudyController::class, 'index'])->where('studyTab', 'planner|focus|cards|notes|grades')->name('study');
        Route::post('study/{studyOperation}', [StudyController::class, 'mutate'])->where('studyOperation', 'item-save|item-toggle|item-delete|session-log|card-save|card-delete|card-review|note-save|note-delete|grade-save|grade-delete')->middleware('throttle:120,1');
        Route::get('{studentSlug}/grades/{result}', [WorkspaceController::class, 'result'])->middleware('module:assessments')->whereNumber('result')->name('student.result');
        Route::get('{studentSlug}/photo', [StudentManagementController::class, 'photo'])->name('student.photo');
        Route::get('qr/{cardIdentifier}', [AttendanceController::class, 'navigate'])->where('cardIdentifier', '[a-f0-9]{32}');
        Route::get('{studentSlug}/card', [AttendanceController::class, 'card'])->middleware('module:progress');
        Route::get('{studentSlug}/{section}', [StudentManagementController::class, 'show'])->where('section', 'overview|grades|attendance|tasks|exams|schedule|account')->name('student.records');
        Route::get('{studentSlug}', [StudentManagementController::class, 'show'])->where('studentSlug', $teacherSlugPattern)->name('student.profile');
    });
});
Route::get('/{teacherSlug}', [FrontendController::class, 'publicPage'])
    ->where('teacherSlug', $teacherSlugPattern)->name('teacher.public');
Route::get('/assets/teachers/{teacherSlug}/avatar', [TeacherManagementController::class, 'avatar'])->where('teacherSlug', $teacherSlugPattern)->name('teacher.avatar');
