<?php

namespace Tests\Database;

use App\Models\Group;
use App\Models\PlatformAdmin;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Owner requests of 2026-12-26: permanent deletion, platform-granted module permissions, empty structure. */
class DeletionAndPermissionsTest extends TestCase
{
    private Tenant $tenant;

    private User $owner;

    private PlatformAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_MYSQL_SCHEMA_TESTS') !== '1') {
            $this->markTestSkipped('Owned disposable MySQL required.');
        }
        $this->assertMatchesRegularExpression('/^othtas_schema_test_[a-z0-9_]+$/', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        config(['hashing.bcrypt.rounds' => 4]);
        $this->travelTo(Carbon::parse('2026-12-03 12:00:00', 'UTC'));
        $this->beforeApplicationDestroyed(fn () => $this->travelBack());
        $this->tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
        app(TenantContext::class)->set($this->tenant);
        $this->owner = $this->tenant->owner;
        $this->admin = PlatformAdmin::firstOrFail();
        $this->admin->forceFill(['password' => 'Admin-Test-Password-123!', 'must_change_password' => false])->save();
    }

    private function login(User|PlatformAdmin $user): void
    {
        Auth::guard('web')->logout();
        Auth::guard('admin')->logout();
        $user->forceFill(['must_change_password' => false])->save();
        $guard = $user instanceof PlatformAdmin ? 'admin' : 'web';
        $this->actingAs($user, $guard)->withSession(['identity.'.$guard.'.version' => $user->auth_version]);
    }

    public function test_student_delete_removes_educational_records_and_keeps_payments_anonymous(): void
    {
        $this->login($this->owner);
        $student = StudentProfile::forTenant($this->tenant)->orderBy('id')->firstOrFail();
        $username = $student->user->username;
        $slug = $student->slug;
        $plan = ['student_ids' => [$student->id], 'kind' => 'monthly', 'amount' => '300.00', 'starts_on' => '2026-12-03', 'label' => null, 'confirmed' => true, 'request_key' => (string) Str::uuid(), 'expected_plans' => [$student->id => null]];
        $this->postJson('/sample-alpha/finance/plan', $plan)->assertOk();
        $this->postJson('/sample-alpha/finance/receipt', ['student_id' => $student->id, 'amount' => '100.00', 'paid_on' => '2026-12-03', 'request_key' => (string) Str::uuid()])->assertOk();
        $own = fn (string $table) => DB::table($table)->where('tenant_id', $this->tenant->id)->where('student_profile_id', $student->id);
        $this->assertGreaterThan(0, $own('enrollments')->count());
        $this->assertGreaterThan(0, $own('attendance_records')->count());

        // Unconfirmed requests are refused.
        $this->postJson('/sample-alpha/students/bulk', ['ids' => [$student->id], 'action' => 'delete'])->assertUnprocessable();
        $this->postJson('/sample-alpha/students/bulk', ['ids' => [$student->id], 'action' => 'delete', 'confirmed' => true])->assertOk();

        foreach (['enrollments', 'attendance_records', 'session_roster_entries', 'task_assignments', 'assessment_recipients', 'assessment_results', 'assessment_attempts', 'student_cards'] as $table) {
            $this->assertSame(0, $own($table)->count(), $table);
        }
        $this->assertSame(1, $own('finance_entries')->count());
        $tombstone = StudentProfile::withTrashed()->findOrFail($student->id);
        $this->assertNotNull($tombstone->purged_at);
        $this->assertTrue($tombstone->trashed());
        $account = User::withTrashed()->findOrFail($student->user_id);
        $this->assertSame('طالب محذوف', $account->name_ar);
        $this->assertNull($account->mobile);
        $this->assertFalse(User::where('tenant_id', $this->tenant->id)->where('username', $username)->exists());

        // Gone from every staff view, and it cannot be restored or deleted twice.
        $this->get('/sample-alpha/'.$slug)->assertNotFound();
        $this->patchJson('/sample-alpha/students/'.$student->id, ['name_ar' => 'x'])->assertNotFound();
        $this->assertTrue(DB::table('student_slugs')->where('tenant_id', $this->tenant->id)->where('slug', $slug)->exists());
        $this->get('/sample-alpha/students?status=archived')->assertInertia(fn (Assert $p) => $p->where('students.data', fn ($rows) => collect($rows)->doesntContain('id', $student->id)));
        $this->postJson('/sample-alpha/students/bulk', ['ids' => [$student->id], 'action' => 'restore', 'confirmed' => true])->assertNotFound();
        $this->postJson('/sample-alpha/finance/receipt', ['student_id' => $student->id, 'amount' => '10.00', 'paid_on' => '2026-12-03', 'request_key' => (string) Str::uuid()])->assertNotFound();
        // Finance history still renders with the anonymous name.
        $this->get('/sample-alpha/finance?month=2026-12')->assertOk();
    }

    public function test_archived_workspace_is_purged_only_with_admin_password_and_link(): void
    {
        $beta = Tenant::whereSlug('sample-beta')->firstOrFail();
        $this->login($this->admin);
        $this->postJson('/admin/tenants/'.$this->tenant->id.'/purge', ['current_password' => 'Admin-Test-Password-123!', 'confirm_slug' => 'sample-alpha', 'confirmed' => true])->assertUnprocessable()->assertJsonValidationErrors('action');
        $this->post('/admin/tenants/'.$beta->id.'/lifecycle', ['action' => 'archive'])->assertRedirect();
        $this->postJson('/admin/tenants/'.$beta->id.'/purge', ['current_password' => 'wrong-password', 'confirm_slug' => 'sample-beta', 'confirmed' => true])->assertJsonValidationErrors('current_password');
        $this->postJson('/admin/tenants/'.$beta->id.'/purge', ['current_password' => 'Admin-Test-Password-123!', 'confirm_slug' => 'sample-alpha', 'confirmed' => true])->assertJsonValidationErrors('confirm_slug');
        $this->post('/admin/tenants/'.$beta->id.'/purge', ['current_password' => 'Admin-Test-Password-123!', 'confirm_slug' => 'sample-beta', 'confirmed' => true])->assertRedirect('/admin/teachers?status=archived');

        $this->assertNull(Tenant::withTrashed()->find($beta->id));
        foreach (['users', 'student_profiles', 'groups', 'class_sessions', 'assessments', 'tasks', 'tenant_slugs', 'activity_logs'] as $table) {
            $this->assertSame(0, DB::table($table)->where('tenant_id', $beta->id)->count(), $table);
        }
        $this->assertGreaterThan(0, DB::table('users')->where('tenant_id', $this->tenant->id)->count());
        $this->assertTrue(DB::table('platform_activity_logs')->where('action', 'workspace.purge')->where('subject_id', $beta->id)->exists());
        $this->assertSame(1, (int) DB::selectOne('SELECT @@FOREIGN_KEY_CHECKS AS v')->v);

        $this->login($this->owner);
        $this->post('/admin/tenants/'.$this->tenant->id.'/purge', ['current_password' => 'x', 'confirm_slug' => 'sample-alpha', 'confirmed' => true])->assertRedirect();
        $this->assertNotNull(Tenant::find($this->tenant->id));
    }

    public function test_platform_grants_modules_and_hides_the_rest_from_the_workspace(): void
    {
        $this->login($this->admin);
        $this->get('/admin/permissions')->assertOk()->assertInertia(fn (Assert $p) => $p->component('WorkspacePermissions')->has('catalog.modules', 4));
        $this->post('/admin/tenants/'.$this->tenant->id.'/permissions', ['modules' => ['assessments'], 'study_tools' => [], 'team_enabled' => false, 'community_enabled' => false])->assertRedirect();
        $this->assertSame(['assessments'], $this->tenant->refresh()->modules);
        $this->postJson('/admin/tenants/'.$this->tenant->id.'/permissions', ['modules' => ['unknown'], 'study_tools' => [], 'team_enabled' => false, 'community_enabled' => false])->assertUnprocessable();
        $this->get('/admin/tenants/'.$this->tenant->id.'/finance')->assertOk();

        $this->login($this->owner);
        foreach (['finance', 'resources', 'attendance', 'tasks', 'portfolio/settings', 'contact', 'resources/reports'] as $path) {
            $this->get('/sample-alpha/'.$path)->assertNotFound();
        }
        $this->get('/sample-alpha/exams')->assertOk();
        $this->get('/sample-alpha/dashboard')->assertInertia(fn (Assert $p) => $p->where('workspaceFeatures.modules', ['assessments']));
        $this->post('/admin/tenants/'.$this->tenant->id.'/permissions', ['modules' => [], 'study_tools' => [], 'team_enabled' => true, 'community_enabled' => true])->assertRedirect();
        $this->assertSame(['assessments'], $this->tenant->refresh()->modules);

        $this->login($this->admin);
        $this->post('/admin/tenants/'.$this->tenant->id.'/permissions', ['modules' => ['finance', 'assessments', 'progress', 'library'], 'study_tools' => ['planner'], 'team_enabled' => false, 'community_enabled' => true])->assertRedirect();
        $this->tenant->refresh();
        $this->assertNull($this->tenant->modules);
        $this->assertSame(['planner'], $this->tenant->study_tools);
        $this->login($this->owner);
        $this->get('/sample-alpha/finance')->assertOk();
    }

    public function test_groups_lessons_and_structure_items_delete_permanently_even_with_history(): void
    {
        $this->login($this->owner);
        $group = Group::forTenant($this->tenant)->orderBy('id')->firstOrFail();
        $this->assertTrue(DB::table('enrollments')->where('group_id', $group->id)->exists());
        $this->deleteJson('/sample-alpha/groups/'.$group->id, ['confirmed' => true])->assertOk();
        $this->assertNull(Group::withTrashed()->find($group->id));
        foreach (['enrollments', 'class_sessions', 'task_groups', 'assessment_groups'] as $table) {
            $this->assertSame(0, DB::table($table)->where('group_id', $group->id)->count(), $table);
        }
        $this->assertSame(0, DB::table('assessments')->where('group_id', $group->id)->count());
        $this->assertGreaterThan(0, StudentProfile::forTenant($this->tenant)->count());

        $subject = Subject::forTenant($this->tenant)->where('code', 'physics')->firstOrFail();
        $this->postJson('/sample-alpha/academics/subjects/'.$subject->id.'/delete', ['confirmed' => true])->assertUnprocessable()->assertJsonValidationErrors('delete');
        $id = $this->postJson('/sample-alpha/academics/subjects', ['name_ar' => 'مادة مؤقتة', 'code' => 'temp-subject'])->assertOk()->json('id');
        $this->postJson('/sample-alpha/academics/subjects/'.$id.'/delete', ['confirmed' => true])->assertOk();
        $this->assertNull(Subject::withTrashed()->find($id));
    }

    public function test_new_workspace_structure_starts_empty_and_portfolio_editor_starts_full(): void
    {
        $this->tenant->forceFill(['academic_structure' => null])->save();
        $this->login($this->owner);
        $this->get('/sample-alpha/academics')->assertInertia(fn (Assert $p) => $p->where('kinds', [])->where('academicTerms.layers.school_years', false));
        $this->get('/sample-alpha/academics/builder')->assertInertia(fn (Assert $p) => $p->where('section', 'builder')->where('structure.preset', 'custom'));

        DB::table('portfolio_handles')->where('tenant_id', $this->tenant->id)->delete();
        DB::table('portfolios')->where('tenant_id', $this->tenant->id)->delete();
        $this->get('/sample-alpha/portfolio/settings')->assertInertia(fn (Assert $p) => $p->whereNot('portfolio.bio_ar', '')->has('portfolio.services', 3)->whereNot('portfolio.headline_ar', '')->where('portfolio.revision', 0));
        $this->assertSame(0, DB::table('portfolios')->where('tenant_id', $this->tenant->id)->count());
    }
}
