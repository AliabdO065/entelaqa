<?php

namespace Tests\Database;

use App\Actions\ManageWorkspaceDelegate;
use App\Enums\AccountRole;
use App\Models\ActivityLog;
use App\Models\FinanceEntry;
use App\Models\PlatformAdmin;
use App\Models\Portfolio;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WorkspaceDelegateTest extends TestCase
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
        $this->tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
        app(TenantContext::class)->set($this->tenant);
        $this->owner = $this->tenant->owner;
        $this->admin = PlatformAdmin::firstOrFail();
        $this->admin->forceFill(['password' => 'Admin-Test-Password-123!', 'must_change_password' => false])->save();
    }

    private function adminLogin(): void
    {
        Auth::guard('web')->logout();
        $this->actingAs($this->admin, 'admin')->withSession(['identity.admin.version' => $this->admin->auth_version]);
    }

    private function login(User $user): void
    {
        Auth::guard('admin')->logout();
        $user->forceFill(['must_change_password' => false])->save();
        $this->actingAs($user, 'web')->withSession(['identity.web.version' => $user->auth_version]);
    }

    private function data(): array
    {
        return ['name_ar' => 'مدير إضافي', 'name_en' => '', 'mobile' => '+201055500222', 'username' => 'workspace-manager', 'confirmed' => true];
    }

    private function delegate(): User
    {
        app(ManageWorkspaceDelegate::class)->run($this->admin, $this->tenant, 'store', $this->data());

        return User::forTenant($this->tenant)->where('workspace_delegate', true)->firstOrFail();
    }

    public function test_admin_creates_independent_credentials_without_replacing_primary_owner(): void
    {
        $this->adminLogin();
        $original = $this->owner->getRawOriginal('password');
        $response = $this->postJson('/admin/tenants/'.$this->tenant->id.'/delegates', $this->data())->assertOk();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $secret = $response->json('credentials.password');
        $delegate = User::whereUsername('workspace-manager')->firstOrFail();
        $this->assertTrue(Hash::check($secret, $delegate->password));
        $this->assertTrue($delegate->must_change_password);
        $this->assertSame(AccountRole::Owner, $delegate->role);
        $this->assertSame($this->owner->id, $this->tenant->owner()->firstOrFail()->id);
        $this->assertSame($original, $this->owner->fresh()->getRawOriginal('password'));
        $this->getJson('/admin/tenants/'.$this->tenant->id.'/delegates')->assertOk()->assertJsonCount(1, 'members')->assertJsonMissingPath('members.0.password');
        $this->postJson('/admin/tenants/'.$this->tenant->id.'/delegates', [...$this->data(), 'mobile' => '+201055500223', 'username' => 'second-manager'])->assertOk();
        $this->getJson('/admin/tenants/'.$this->tenant->id.'/delegates')->assertJsonCount(2, 'members');
        $this->assertStringNotContainsString($secret, ActivityLog::where('action', 'workspace_delegate.store')->get()->toJson());
    }

    public function test_tenant_users_cannot_manage_full_permission_accounts_or_inject_roles(): void
    {
        foreach ([$this->owner, User::factory()->forTenant($this->tenant)->create(['role' => 'instructor']), User::factory()->forTenant($this->tenant)->create(['role' => 'student'])] as $user) {
            $this->login($user);
            $this->postJson('/admin/tenants/'.$this->tenant->id.'/delegates', $this->data())->assertRedirect('/admin/login');
            $this->postJson('/sample-alpha/delegates', $this->data())->assertMethodNotAllowed();
        }
        $this->adminLogin();
        $this->postJson('/admin/tenants/'.$this->tenant->id.'/delegates', [...$this->data(), 'role' => 'owner', 'workspace_delegate' => true])->assertUnprocessable();
        $this->assertSame(0, User::forTenant($this->tenant)->where('workspace_delegate', true)->count());
    }

    public function test_full_permission_delegate_can_open_owner_modules_but_not_other_workspaces(): void
    {
        $delegate = $this->delegate();
        $this->tenant->forceFill(['team_enabled' => true, 'community_enabled' => true])->save();
        foreach (['dashboard', 'finance', 'teachers', 'resources', 'resources/reports', 'exams', 'grades', 'tasks', 'attendance', 'academics', 'contact', 'community', 'portfolio/settings'] as $section) {
            $this->login($delegate);
            $this->get('/sample-alpha/'.$section)->assertOk();
        }
        $this->get('/sample-beta/finance')->assertNotFound();
        $this->postJson('/sample-alpha/teachers/settings', ['enabled' => false, 'confirmed' => true])->assertForbidden();
        $this->assertSame($this->owner->id, $delegate->portfolioUserId());
    }

    public function test_delegate_edits_shared_owner_portfolio_with_own_audit_and_revision_protection(): void
    {
        $delegate = $this->delegate();
        $payload = ['expected_revision' => 0, 'handle' => 'shared-owner-page', 'name_ar' => 'المساحة', 'name_en' => '', 'headline_ar' => 'تعلم معنا', 'headline_en' => '', 'bio_ar' => 'نبذة المساحة', 'bio_en' => '', 'skills' => [], 'services' => [], 'brand_mode' => 'text', 'published' => false];
        $this->login($delegate);
        $this->postJson('/sample-alpha/portfolio/settings', $payload)->assertOk();
        $portfolio = Portfolio::forTenant($this->tenant)->firstOrFail();
        $this->assertSame($this->owner->id, $portfolio->user_id);
        $this->assertSame($delegate->id, ActivityLog::where('action', 'portfolio.update')->latest('id')->value('actor_user_id'));
        $this->login($this->owner);
        $this->get('/sample-alpha/portfolio/settings')->assertInertia(fn (Assert $page) => $page->where('portfolio.handle', 'shared-owner-page')->where('portfolio.revision', 1));
        $this->postJson('/sample-alpha/portfolio/settings', $payload)->assertConflict();
        $this->assertSame(1, Portfolio::forTenant($this->tenant)->count());
    }

    public function test_admin_suspension_and_reset_revoke_only_delegate_sessions_and_foreign_ids_fail(): void
    {
        $delegate = $this->delegate();
        $version = $delegate->auth_version;
        $ownerVersion = $this->owner->auth_version;
        app(ManageWorkspaceDelegate::class)->run($this->admin, $this->tenant, 'suspend', ['expected_version' => $version], $delegate->id);
        $this->actingAs($delegate, 'web')->withSession(['identity.web.version' => $version]);
        $this->get('/sample-alpha/dashboard')->assertRedirect('/sample-alpha/login');
        $this->assertSame($ownerVersion, $this->owner->fresh()->auth_version);
        $this->adminLogin();
        $url = '/admin/tenants/'.$this->tenant->id.'/delegates/'.$delegate->id.'/';
        $this->postJson($url.'reactivate', ['confirmed' => true, 'expected_version' => $version])->assertConflict();
        $this->postJson('/admin/tenants/'.$this->tenant->id.'/delegates/'.$this->owner->id.'/archive', ['confirmed' => true, 'expected_version' => $ownerVersion])->assertNotFound();
        $this->postJson('/admin/tenants/'.Tenant::whereSlug('sample-beta')->value('id').'/delegates/'.$delegate->id.'/archive', ['confirmed' => true, 'expected_version' => $delegate->fresh()->auth_version])->assertNotFound();
        $this->postJson($url.'reset', ['confirmed' => true, 'expected_version' => $delegate->fresh()->auth_version, 'current_password' => 'wrong-password'])->assertUnprocessable();
        $response = $this->postJson($url.'reset', ['confirmed' => true, 'expected_version' => $delegate->fresh()->auth_version, 'current_password' => 'Admin-Test-Password-123!'])->assertOk();
        $this->assertTrue(Hash::check($response->json('credentials.password'), $delegate->fresh()->password));
        $this->assertSame($ownerVersion, $this->owner->fresh()->auth_version);
    }

    public function test_primary_owner_uniqueness_and_nonowner_delegate_constraint_are_retained(): void
    {
        $this->delegate();
        foreach ([['role' => 'owner', 'workspace_delegate' => false], ['role' => 'student', 'workspace_delegate' => true]] as $attributes) {
            try {
                DB::transaction(fn () => User::factory()->forTenant($this->tenant)->create($attributes));
                $this->fail('Invalid identity should be rejected by the database.');
            } catch (QueryException) {
                $this->assertTrue(true);
            }
        }
        DB::transaction(fn () => User::factory()->forTenant($this->tenant)->create(['role' => 'owner', 'workspace_delegate' => true]));
        $this->assertSame(2, User::forTenant($this->tenant)->where('workspace_delegate', true)->count());
        $this->assertSame($this->owner->id, $this->tenant->owner()->firstOrFail()->id);
    }

    public function test_temporary_login_requires_password_change_and_keeps_primary_credentials_independent(): void
    {
        $result = app(ManageWorkspaceDelegate::class)->run($this->admin, $this->tenant, 'store', $this->data());
        $temporary = $result['credentials']['password'];
        $ownerPassword = $this->owner->getRawOriginal('password');
        $this->post('/sample-alpha/login', ['login_method' => 'username', 'username' => 'workspace-manager', 'password' => $temporary])->assertRedirect('/sample-alpha/change-password');
        $this->get('/sample-alpha/change-password')->assertOk();
        $this->get('/sample-alpha/finance')->assertRedirect('/sample-alpha/change-password');
        $this->put('/sample-alpha/change-password', ['current_password' => $temporary, 'password' => 'Manager-Personal-Password-456!', 'password_confirmation' => 'Manager-Personal-Password-456!'])->assertRedirect('/sample-alpha/dashboard');
        $this->get('/sample-alpha/dashboard')->assertOk();
        $this->assertSame($ownerPassword, $this->owner->fresh()->getRawOriginal('password'));
        $this->assertFalse(User::whereUsername('workspace-manager')->firstOrFail()->must_change_password);
    }

    public function test_delegate_records_expense_with_actual_actor_and_cannot_create_platform_expense(): void
    {
        $delegate = $this->delegate();
        $this->login($delegate);
        $data = ['amount' => '100.00', 'paid_on' => now()->toDateString(), 'category' => 'hosting', 'description' => 'Fictional verification expense', 'request_key' => (string) Str::uuid()];
        $this->postJson('/sample-alpha/finance/expense', $data)->assertOk();
        $entry = FinanceEntry::forTenant($this->tenant)->where('request_key', $data['request_key'])->firstOrFail();
        $this->assertSame($delegate->id, $entry->created_by_user_id);
        $this->assertSame('100.00', $entry->amount);
        $this->postJson('/admin/finance/expense', $data)->assertRedirect('/admin/login');
    }

    public function test_admin_updates_and_archives_only_delegate_and_retains_history(): void
    {
        $delegate = $this->delegate();
        $this->adminLogin();
        $url = '/admin/tenants/'.$this->tenant->id.'/delegates/'.$delegate->id.'/';
        $this->postJson($url.'update', [...$this->data(), 'username' => 'renamed-manager', 'expected_version' => $delegate->auth_version])->assertOk();
        $this->assertGreaterThan($delegate->auth_version, $delegate->fresh()->auth_version);
        $this->postJson($url.'archive', ['confirmed' => true, 'expected_version' => $delegate->fresh()->auth_version])->assertOk();
        $this->assertNotNull(User::withTrashed()->findOrFail($delegate->id)->deleted_at);
        $this->assertSame($this->owner->id, $this->tenant->owner()->firstOrFail()->id);
        $this->assertSame(1, ActivityLog::where('action', 'workspace_delegate.archive')->where('subject_id', $delegate->id)->count());
        $this->postJson('/admin/tenants/'.$this->tenant->id.'/delegates', [...$this->data(), 'username' => 'replacement-manager', 'mobile' => '+201055500224'])->assertOk();
        $this->assertSame(2, User::withTrashed()->forTenant($this->tenant)->where('workspace_delegate', true)->count());
    }

    public function test_platform_manager_directory_lists_many_managers_across_workspaces_for_admins_only(): void
    {
        $this->adminLogin();
        $beta = Tenant::whereSlug('sample-beta')->firstOrFail();
        foreach ([[$this->tenant, 'manager-one', '+201055500301'], [$this->tenant, 'manager-two', '+201055500302'], [$beta, 'manager-three', '+201055500303']] as [$tenant, $username, $mobile]) {
            $this->postJson('/admin/tenants/'.$tenant->id.'/delegates', [...$this->data(), 'username' => $username, 'mobile' => $mobile])->assertOk();
        }
        $response = $this->get('/admin/managers')->assertOk();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $response->assertInertia(fn (Assert $page) => $page->component('WorkspaceManagers')->has('members.data', 3)->missing('members.data.0.password')->where('limit', ManageWorkspaceDelegate::LIMIT));
        $this->get('/admin/managers?workspace='.$beta->id)->assertInertia(fn (Assert $page) => $page->has('members.data', 1)->where('members.data.0.username', 'manager-three')->where('members.data.0.workspace.id', $beta->id));
        $this->get('/admin/managers?search=manager-two')->assertInertia(fn (Assert $page) => $page->has('members.data', 1));
        $this->get('/admin/managers?status=archived')->assertSessionHasErrors('status');
        $this->login($this->owner);
        $this->get('/admin/managers')->assertRedirect();
    }
}
