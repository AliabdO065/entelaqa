<?php

namespace Tests\Feature;

use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Support\WorkspaceSlugs;
use Tests\TestCase;

class EntryRoutesTest extends TestCase
{
    public function test_global_entries_reach_the_separate_admin_login_for_guests(): void
    {
        $this->get('/login')->assertRedirect('/admin/login');
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/admin/dashboard')->assertRedirect('/admin/login');
        $this->post('/dashboard')->assertStatus(405);
    }

    private function account(string $role): User
    {
        $tenant = (new Tenant)->forceFill(['slug' => 'sample-alpha', 'status' => 'active', 'team_enabled' => true]);
        $tenant->id = 900;
        // This presentation suite has no persisted accounts; model the refreshed identity
        // snapshot explicitly. Real revocation is exercised against MySQL.
        $user = (new class extends User
        {
            protected $table = 'users';

            public function fresh($with = [])
            {
                return clone $this;
            }
        })->forceFill(['tenant_id' => 900, 'role' => $role, 'status' => 'active', 'must_change_password' => false]);
        $user->id = 901;
        $user->auth_version = 1;
        $user->setRelation('tenant', $tenant);
        $user->setRelation('studentProfile', new StudentProfile(['slug' => 'own-student']));
        $this->mock(WorkspaceSlugs::class, function ($mock) use ($tenant) {
            $mock->shouldReceive('resolve')->with('sample-alpha')->andReturn($tenant);
            $mock->shouldReceive('redirect')->andReturnNull();
        });
        $this->actingAs($user, 'web')->withSession(['identity.web.version' => 1]);

        return $user;
    }

    public function test_teacher_admin_alias_reuses_the_existing_home_and_guard(): void
    {
        $this->account('owner');
        $this->get('/sample-alpha/admin')->assertRedirect('/sample-alpha/dashboard');
        $this->get('/sample-alpha/login')->assertRedirect('/sample-alpha/dashboard');
        $this->get('/login')->assertRedirect('/sample-alpha/login');
        $this->get('/admin/dashboard')->assertRedirect('/admin/login');
    }

    public function test_student_entries_never_open_teacher_management(): void
    {
        $this->account('student');
        foreach (['admin', 'login', 'dashboard'] as $entry) {
            $this->get('/sample-alpha/'.$entry)->assertRedirect('/sample-alpha/own-student');
        }
    }

    public function test_instructor_entry_uses_the_scoped_dashboard(): void
    {
        $this->account('instructor');
        $this->get('/sample-alpha/login')->assertRedirect('/sample-alpha/dashboard');
        $this->get('/sample-alpha/admin')->assertRedirect('/sample-alpha/dashboard');
    }

    public function test_temporary_password_gate_still_applies_to_dashboard(): void
    {
        $this->account('student')->must_change_password = true;
        $this->get('/sample-alpha/dashboard')->assertRedirect('/sample-alpha/change-password');
    }

    public function test_temporary_accounts_can_open_the_required_password_form(): void
    {
        foreach (['owner', 'instructor'] as $role) {
            $actor = $this->account($role);
            $actor->must_change_password = true;
            $actor->tenant->setRelation('owner', null);
            $this->get('/sample-alpha/login')->assertRedirect('/sample-alpha/change-password');
            $this->get('/sample-alpha/change-password')->assertOk()
                ->assertInertia(fn ($page) => $page->component('ChangePassword')
                    ->where('action', '/sample-alpha/change-password'));
        }
    }

    public function test_string_hydrated_tenant_id_keeps_first_login_in_its_workspace(): void
    {
        $actor = $this->account('owner');
        $actor->setRawAttributes([...$actor->getAttributes(), 'tenant_id' => '900']);
        $actor->must_change_password = true;
        $actor->tenant->setRelation('owner', null);
        $this->get('/sample-alpha/change-password')->assertOk()
            ->assertInertia(fn ($page) => $page->component('ChangePassword'));
    }

    public function test_alternate_entries_do_not_allow_cross_tenant_access(): void
    {
        $this->account('owner');
        $other = (new Tenant)->forceFill(['id' => 902, 'slug' => 'sample-beta', 'status' => 'active']);
        $this->app->instance(WorkspaceSlugs::class, \Mockery::mock(WorkspaceSlugs::class, function ($mock) use ($other) {
            $mock->shouldReceive('resolve')->with('sample-beta')->andReturn($other);
        }));
        $this->get('/sample-beta/dashboard')->assertNotFound();
    }
}
