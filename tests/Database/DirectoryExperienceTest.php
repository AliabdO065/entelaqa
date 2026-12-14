<?php

namespace Tests\Database;

use App\Models\PlatformAdmin;
use App\Models\Portfolio;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DirectoryExperienceTest extends TestCase
{
    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_MYSQL_SCHEMA_TESTS') !== '1') {
            $this->markTestSkipped('Requires an owned disposable MySQL database.');
        }
        $this->assertMatchesRegularExpression('/^othtas_schema_test_[a-z0-9_]+$/', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        $this->tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
        $owner = $this->tenant->owner;
        $owner->forceFill(['must_change_password' => false])->save();
        $this->actingAs($owner, 'web')->withSession(['identity.web.version' => $owner->auth_version]);
    }

    public function test_academic_translation_can_be_omitted_but_invalid_types_are_rejected(): void
    {
        $id = $this->postJson('/sample-alpha/academics/subjects', ['name_ar' => 'Fictional Arabic subject', 'code' => 'ux-subject'])->assertOk()->json('id');
        $this->assertSame('Fictional Arabic subject', Subject::findOrFail($id)->name_en);
        $this->postJson('/sample-alpha/academics/subjects', ['name_ar' => 'Fictional subject', 'name_en' => ['bad'], 'code' => 'invalid-type'])->assertUnprocessable();
    }

    public function test_student_directory_sorts_all_results_without_cross_tenant_rows(): void
    {
        $expected = StudentProfile::forTenant($this->tenant)->get()->sortBy(fn ($s) => $s->user->name_ar)->first()->id;
        $response = $this->get('/sample-alpha/students?sort=name&direction=asc')->assertOk();
        $response->assertInertia(fn (Assert $p) => $p->where('students.data.0.id', $expected));
        $this->getJson('/sample-alpha/students?sort=password&direction=asc')->assertUnprocessable();
        $this->getJson('/sample-alpha/students?sort=name&direction=drop')->assertUnprocessable();
    }

    public function test_finance_ordering_is_allowlisted_and_keeps_tenant_context(): void
    {
        $this->get('/sample-alpha/finance?sort=fnBalance&direction=asc')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('base', '/sample-alpha')->where('platform', false));
        $this->getJson('/sample-alpha/finance?sort=password')->assertUnprocessable();
    }

    public function test_teacher_directory_sort_works_for_admin_and_remains_forbidden_to_tenant_owner(): void
    {
        $this->get('/admin/teachers?sort=students&direction=asc')->assertRedirect('/admin/login');
        $admin = PlatformAdmin::firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($admin, 'admin')->withSession(['identity.admin.version' => $admin->auth_version]);
        $this->get('/admin/teachers?sort=students&direction=asc')->assertOk();
        $this->getJson('/admin/teachers?sort=owner_password')->assertUnprocessable();
    }

    public function test_student_portfolio_accepts_arabic_only_nested_fields_and_exposes_no_other_account(): void
    {
        $student = StudentProfile::forTenant($this->tenant)->firstOrFail()->user;
        $student->forceFill(['must_change_password' => false])->save();
        $this->actingAs($student, 'web')->withSession(['identity.web.version' => $student->auth_version]);
        $this->postJson('/sample-alpha/portfolio/settings', [
            'handle' => 'ux-fictional-profile', 'name_ar' => 'Fictional public name',
            'headline_ar' => 'Fictional headline', 'bio_ar' => 'Explicitly authored public biography.',
            'skills' => [['ar' => 'Design']],
            'services' => [['title' => ['ar' => 'Fictional service'], 'description' => ['ar' => 'Fictional service description']]],
            'brand_mode' => 'text', 'brand_label' => 'UX', 'published' => false, 'expected_revision' => 0,
        ])->assertOk();
        $row = Portfolio::forTenant($this->tenant)->where('user_id', $student->id)->firstOrFail();
        $this->assertSame($row->name_ar, $row->name_en);
        $this->assertSame('Design', $row->skills[0]['en']);
        $this->get('/sample-alpha/portfolio/settings')->assertInertia(fn (Assert $p) => $p
            ->where('accountViewer.name.ar', $student->name_ar)
            ->missing('accountViewer.mobile')->missing('accountViewer.password'));
        $this->get('/sample-alpha/finance')->assertForbidden();
    }
}
