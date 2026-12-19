<?php

namespace Tests\Database;

use App\Models\PlatformAdmin;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\StudentProfilePolicy;
use App\Rules\PasswordBytes;
use App\Support\AccountPasswords;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class WorkspaceFeatureAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_MYSQL_SCHEMA_TESTS') !== '1') {
            $this->markTestSkipped('Owned disposable MySQL required.');
        }$this->assertMatchesRegularExpression('/^othtas_schema_test_[a-z0-9_]+$/', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        config(['hashing.bcrypt.rounds' => 4]);
    }

    public function test_only_admin_controls_workspace_modules_and_disabled_community_fails_closed(): void
    {
        $tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
        $owner = $tenant->owner;
        $owner->forceFill(['must_change_password' => false])->save();
        $this->actingAs($owner, 'web')->withSession(['identity.web.version' => $owner->auth_version]);
        $this->postJson('/sample-alpha/teachers/settings', ['enabled' => true, 'confirmed' => true])->assertForbidden();
        $this->patchJson('/sample-alpha/settings', ['name_ar' => $tenant->name_ar, 'published' => false, 'specializations' => [], 'public_grade_levels' => [], 'team_enabled' => true, 'community_enabled' => true])->assertUnprocessable();
        $admin = PlatformAdmin::firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($admin, 'admin')->withSession(['identity.admin.version' => $admin->auth_version]);
        $this->patchJson('/admin/tenants/'.$tenant->id, ['name_ar' => $tenant->name_ar, 'owner_name_ar' => $owner->name_ar, 'mobile' => $owner->mobile, 'slug' => $tenant->slug, 'status' => 'active', 'owner_status' => 'active', 'published' => false, 'specializations' => [], 'public_grade_levels' => [], 'team_enabled' => true, 'community_enabled' => false])->assertOk();
        $this->assertTrue($tenant->fresh()->team_enabled);
        $this->assertFalse($tenant->fresh()->community_enabled);
        $this->actingAs($owner->fresh(), 'web')->withSession(['identity.web.version' => $owner->fresh()->auth_version]);
        $this->get('/sample-alpha/teachers')->assertOk();
        $this->get('/sample-alpha/community')->assertForbidden();
        $this->postJson('/sample-alpha/community', [])->assertForbidden();
    }

    public function test_generated_passwords_meet_the_change_rules_and_student_ownership_survives_string_keys(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $secret = AccountPasswords::generate();
            $this->assertTrue(Validator::make(['password' => $secret], ['password' => ['required', AccountPasswords::rule(), new PasswordBytes]])->passes());
        }
        $tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
        $student = StudentProfile::forTenant($tenant)->firstOrFail();
        $user = $student->user;
        $user->forceFill(['password' => AccountPasswords::generate(), 'must_change_password' => true])->save();
        $plain = AccountPasswords::generate();
        $user->forceFill(['password' => $plain])->save();
        $this->actingAs($user, 'web')->withSession(['identity.web.version' => $user->auth_version]);
        $new = AccountPasswords::generate();
        $this->put('/sample-alpha/change-password', ['current_password' => $plain, 'password' => $new, 'password_confirmation' => $new])->assertRedirect('/sample-alpha/'.$student->slug);
        $this->get('/sample-alpha/'.$student->slug)->assertOk();
        $student->setRawAttributes([...$student->getAttributes(), 'tenant_id' => (string) $tenant->id, 'user_id' => (string) $user->id]);
        app(TenantContext::class)->set($tenant);
        $this->assertTrue((new StudentProfilePolicy)->view($user->fresh(), $student)->allowed());
        $other = User::forTenant(Tenant::whereSlug('sample-beta')->firstOrFail())->where('role', 'student')->firstOrFail();
        $this->assertFalse((new StudentProfilePolicy)->view($other, $student)->allowed());
    }
}
