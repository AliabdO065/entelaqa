<?php

namespace Tests\Database;

use App\Actions\InitializeFirstWorkspace;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WorkspaceInitializationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_MYSQL_SCHEMA_TESTS') !== '1') {
            $this->markTestSkipped('Requires an explicitly selected disposable MySQL verification database.');
        }
        $this->assertMatchesRegularExpression('/^othtas_schema_test_[a-z0-9_]+$/', DB::connection()->getDatabaseName());
        $this->assertSame('mysql', DB::connection()->getDriverName());
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        config(['hashing.bcrypt.rounds' => 4]);
    }

    public function test_initialization_creates_a_real_independent_owner_and_preserves_admin_credentials(): void
    {
        $admin = PlatformAdmin::firstOrFail();
        $originalHash = $admin->password;
        $tenant = app(InitializeFirstWorkspace::class)->handle($admin, 'Independent-Teacher-123!');
        $owner = $tenant->owner()->firstOrFail();
        $this->assertSame('physics-studio', $tenant->slug);
        $this->assertSame($admin->mobile, $owner->mobile);
        $this->assertTrue($owner->must_change_password);
        $this->assertTrue(Hash::check('Independent-Teacher-123!', $owner->password));
        $this->assertNotSame($originalHash, $owner->password);
        $this->assertSame($originalHash, $admin->fresh()->password);
        $this->assertDatabaseHas('activity_logs', ['tenant_id' => $tenant->id, 'actor_admin_id' => $admin->id, 'action' => 'workspace.initialized']);
        $this->post('/physics-studio/login', ['mobile' => $owner->mobile, 'password' => 'Independent-Teacher-123!'])->assertRedirect('/physics-studio/change-password');
        $this->assertAuthenticatedAs($owner, 'web');
        $this->assertGuest('admin');
    }

    public function test_existing_or_archived_workspace_is_never_overwritten_or_reactivated(): void
    {
        $admin = PlatformAdmin::firstOrFail();
        $tenant = app(InitializeFirstWorkspace::class)->handle($admin, 'Independent-Teacher-123!');
        $originalHash = $tenant->owner->password;
        $tenant->delete();
        try {
            app(InitializeFirstWorkspace::class)->handle($admin, 'Another-Teacher-Password-123!');
            $this->fail('Existing workspace was overwritten.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('workspace', $exception->errors());
        }
        $this->assertTrue($tenant->fresh()->trashed());
        $this->assertSame($originalHash, $tenant->owner->fresh()->password);
        $this->assertSame(1, Tenant::withTrashed()->whereSlug('physics-studio')->count());
    }

    public function test_only_active_platform_administrators_can_initialize_a_workspace(): void
    {
        $this->assertFalse(Gate::forUser(User::firstOrFail())->allows('initialize', Tenant::class));
        $admin = PlatformAdmin::firstOrFail();
        $admin->forceFill(['status' => 'suspended'])->save();
        $this->expectException(AuthorizationException::class);
        app(InitializeFirstWorkspace::class)->handle($admin, 'Independent-Teacher-123!');
    }

    public function test_invalid_password_or_reserved_slug_creates_no_partial_accounts(): void
    {
        $before = User::count();
        $admin = PlatformAdmin::firstOrFail();
        foreach (['short', str_repeat('A', 73)] as $password) {
            try {
                app(InitializeFirstWorkspace::class)->handle($admin, $password);
                $this->fail('Invalid password was accepted.');
            } catch (ValidationException $exception) {
                $this->assertStringNotContainsString($password, $exception->getMessage());
            }
        }
        config(['marketing.featured_teacher' => 'admin', 'marketing.teachers.admin' => config('marketing.teachers.physics-studio')]);
        try {
            app(InitializeFirstWorkspace::class)->handle($admin, 'Independent-Teacher-123!');
            $this->fail('Reserved slug was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('workspace', $exception->errors());
        }
        $this->assertSame($before, User::count());
        $this->assertFalse(Tenant::whereSlug('physics-studio')->exists());
    }
}
