<?php

namespace Tests\Database;

use App\Models\PlatformAdmin;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ScalabilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_MYSQL_SCHEMA_TESTS') !== '1') {
            $this->markTestSkipped('Requires an owned disposable MySQL database.');
        }
        $this->assertMatchesRegularExpression('/^othtas_schema_test_[a-z0-9_]+$/', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
    }

    public function test_workspace_choices_are_bounded_searchable_and_keep_the_selected_workspace(): void
    {
        Tenant::factory()->count(45)->create();
        $chosen = Tenant::factory()->create(['name_en' => 'Distinct Search Workspace']);
        $admin = PlatformAdmin::firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($admin, 'admin')->withSession(['identity.admin.version' => $admin->auth_version]);
        $this->get('/admin/students?workspace='.$chosen->id)->assertOk()->assertInertia(fn (Assert $p) => $p
            ->has('workspaces', 21)->has('workspacePagination.data', 20)->where('workspace.id', $chosen->id)
            ->where('workspaces.0.id', $chosen->id)->where('workspacePagination.per_page', 20));
        $this->get('/admin/students?workspace_search=Distinct')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->has('workspaces', 1)->where('workspaces.0.id', $chosen->id));
        $this->get('/admin/students?workspace_page=2')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->has('workspaces', 20)->where('workspacePagination.current_page', 2));
    }

    public function test_identifier_search_is_normalized_scoped_and_does_not_interpret_wildcards(): void
    {
        $tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
        $owner = $tenant->owner;
        $owner->forceFill(['must_change_password' => false])->save();
        $student = $tenant->studentProfiles()->whereSlug('learner-1')->firstOrFail();
        $student->user->forceFill(['username' => 'unique.learner', 'mobile' => '+201012345678'])->save();
        $this->actingAs($owner)->withSession(['identity.web.version' => $owner->auth_version]);
        foreach (['mobile' => '٠١٠١٢٣٤٥٦٧٨', 'username' => 'UNIQUE.', 'slug' => 'learner-1'] as $field => $search) {
            $this->get('/sample-alpha/students?'.http_build_query(['search_by' => $field, 'search' => $search]))
                ->assertOk()->assertInertia(fn (Assert $p) => $p->has('students.data', 1)->where('students.data.0.id', $student->id));
        }
        foreach (['username', 'slug'] as $field) {
            $this->get('/sample-alpha/students?'.http_build_query(['search_by' => $field, 'search' => '%']))
                ->assertOk()->assertInertia(fn (Assert $p) => $p->has('students.data', 0));
        }
        $this->get('/sample-alpha/students?search_by=mobile&search=%2B9990000000021')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('students.data', 0));
        $this->getJson('/sample-alpha/students?workspace_search=other')->assertUnprocessable();
        $this->getJson('/sample-alpha/students?search_by=password')->assertUnprocessable();
    }

    public function test_global_mobile_lookup_has_an_index_without_losing_tenant_identity_uniqueness(): void
    {
        $plan = DB::selectOne('EXPLAIN SELECT id FROM users WHERE mobile = ?', ['+9990000000011']);
        $this->assertSame('users_mobile_directory_ix', $plan->key);
        foreach (['users_username_directory_ix', 'student_slug_directory_ix'] as $index) {
            $this->assertNotNull(DB::selectOne('SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND INDEX_NAME = ? LIMIT 1', [$index]));
        }
    }

    public function test_teacher_identifier_search_remains_admin_only_and_does_not_search_names_in_identifier_mode(): void
    {
        $tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
        $owner = $tenant->owner;
        $owner->forceFill(['username' => 'owner.search', 'mobile' => '+201012345678', 'must_change_password' => false])->save();
        $this->actingAs($owner)->withSession(['identity.web.version' => $owner->auth_version]);
        $this->get('/admin/teachers?search_by=username&search=owner.')->assertRedirect('/admin/login');
        $admin = PlatformAdmin::firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($admin, 'admin')->withSession(['identity.admin.version' => $admin->auth_version]);
        foreach (['mobile' => '01012345678', 'username' => 'OWNER.', 'slug' => 'sample-alpha'] as $field => $value) {
            $this->get('/admin/teachers?'.http_build_query(['search_by' => $field, 'search' => $value]))
                ->assertOk()->assertInertia(fn (Assert $p) => $p->has('workspaces.data', 1)->where('workspaces.data.0.id', $tenant->id));
        }
        $this->get('/admin/teachers?search_by=username&search=sample-alpha')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('workspaces.data', 0));
    }
}
