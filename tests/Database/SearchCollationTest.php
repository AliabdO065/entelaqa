<?php

namespace Tests\Database;

use App\Models\ClassSession;
use App\Models\ContactLead;
use App\Models\Group;
use App\Models\PlatformAdmin;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SearchCollationTest extends TestCase
{
    private Tenant $tenant;

    private StudentProfile $student;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_MYSQL_SCHEMA_TESTS') !== '1') {
            $this->markTestSkipped('Owned disposable MySQL required.');
        }
        $this->assertMatchesRegularExpression('/^othtas_schema_test_[a-z0-9_]+$/', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        $this->tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
        $this->student = $this->tenant->studentProfiles()->firstOrFail();
        $this->student->user->forceFill(['name_ar' => 'سارة رحمن', 'name_en' => 'Sara Rahman'])->save();
        $foreign = Tenant::whereSlug('sample-beta')->firstOrFail()->studentProfiles()->firstOrFail();
        $foreign->user->forceFill(['name_ar' => 'سارة رحمن'])->save();
        $this->login($this->tenant->owner);
    }

    private function login(User|PlatformAdmin $actor): void
    {
        $actor->forceFill(['must_change_password' => false])->save();
        $guard = $actor instanceof PlatformAdmin ? 'admin' : 'web';
        $this->actingAs($actor, $guard)->withSession(['identity.'.$guard.'.version' => $actor->auth_version]);
    }

    public function test_arabic_student_directory_and_identifier_modes_are_safe_and_scoped(): void
    {
        $this->get('/sample-alpha/students?'.http_build_query(['search' => 'سارة رحمن']))->assertOk()->assertInertia(fn (Assert $p) => $p->where('students.total', 1)->where('students.data.0.id', $this->student->id));
        foreach (['username', 'slug'] as $field) {
            $this->get('/sample-alpha/students?'.http_build_query(['search' => 'سارة رحمن', 'search_by' => $field]))->assertOk()->assertInertia(fn (Assert $p) => $p->where('students.total', 0));
        }
    }

    public function test_arabic_search_in_candidates_attendance_and_inquiries_does_not_convert_ascii_fields(): void
    {
        $query = http_build_query(['search' => 'سارة رحمن']);
        $this->getJson('/sample-alpha/exams/candidates?'.$query)->assertOk()->assertJsonPath('students.total', 1)->assertJsonPath('students.data.0.id', $this->student->id);
        $group = Group::forTenant($this->tenant)->firstOrFail();
        $this->get('/sample-alpha/groups/'.$group->id.'?'.http_build_query(['student_search' => 'سارة رحمن']))->assertOk();
        $session = ClassSession::forTenant($this->tenant)->firstOrFail();
        $this->get('/sample-alpha/attendance/'.$session->id.'?'.$query)->assertOk();
        ContactLead::factory()->forTenant($this->tenant)->create(['name' => 'سارة رحمن']);
        $this->get('/sample-alpha/contact?'.$query)->assertOk()->assertInertia(fn (Assert $p) => $p->where('leads.total', 1));
    }

    public function test_arabic_platform_teacher_and_workspace_choice_searches_work(): void
    {
        $this->tenant->forceFill(['name_ar' => 'أكاديمية البيان'])->save();
        $this->login(PlatformAdmin::firstOrFail());
        $this->get('/admin/teachers?'.http_build_query(['search' => 'أكاديمية البيان']))->assertOk()->assertInertia(fn (Assert $p) => $p->where('workspaces.total', 1)->where('workspaces.data.0.id', $this->tenant->id));
        foreach (['username', 'slug'] as $field) {
            $this->get('/admin/teachers?'.http_build_query(['search' => 'أكاديمية البيان', 'search_by' => $field]))->assertOk()->assertInertia(fn (Assert $p) => $p->where('workspaces.total', 0));
        }
        $this->get('/admin/students?'.http_build_query(['workspace_search' => 'أكاديمية البيان']))->assertOk()->assertInertia(fn (Assert $p) => $p->has('workspaces', 1)->where('workspaces.0.id', $this->tenant->id));
    }
}
