<?php

namespace Tests\Database;

use App\Models\ActivityLog;
use App\Models\PlatformAdmin;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StudentManagementTest extends TestCase
{
    private Tenant $tenant;

    private Tenant $other;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_MYSQL_SCHEMA_TESTS') !== '1') {
            $this->markTestSkipped('Requires an owned disposable MySQL database.');
        }
        $this->assertMatchesRegularExpression('/^othtas_schema_test_[a-z0-9_]+$/', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        config(['hashing.bcrypt.rounds' => 4]);
        $this->tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
        $this->other = Tenant::whereSlug('sample-beta')->firstOrFail();
        $this->owner = $this->tenant->owner;
        $this->owner->forceFill(['password' => 'Staff-Password-123!', 'must_change_password' => false])->save();
        $this->actingAs($this->owner)->withSession(['identity.web.version' => $this->owner->auth_version]);
    }

    private function data(array $extra = []): array
    {
        return [...['name_ar' => 'Fictional learner', 'mobile' => '01098765432', 'slug' => 'new-learner', 'group_ids' => []], ...$extra];
    }

    private function csv(string $contents): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('students.csv', $contents);
    }

    public function test_create_is_atomic_scoped_and_returns_new_credentials_only_once(): void
    {
        $ids = $this->tenant->groups()->pluck('id')->take(2)->all();
        $response = $this->postJson('/sample-alpha/students', $this->data(['group_ids' => $ids, 'guardian_name' => 'Private guardian', 'guardian_mobile' => '01112345678']))->assertCreated();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $student = StudentProfile::forTenant($this->tenant)->whereSlug('new-learner')->firstOrFail();
        $this->assertTrue(Hash::check($response->json('credentials.0.password'), $student->user->password));
        $this->assertTrue($student->user->must_change_password);
        $this->assertSame('student', $student->user->role->value);
        $this->assertEqualsCanonicalizing($ids, $student->enrollments()->whereNull('left_at')->pluck('group_id')->all());
        $this->assertStringNotContainsString('Private guardian', DB::table('student_profiles')->where('id', $student->id)->value('guardian_name'));
        $this->assertStringNotContainsString($response->json('credentials.0.password'), ActivityLog::forTenant($this->tenant)->get()->toJson());
        $this->get('/sample-alpha/new-learner')->assertOk()->assertInertia(fn (Assert $p) => $p->missing('credentials')->missing('student.password')->where('student.guardian_name', 'Private guardian'));
    }

    public function test_mobile_is_optional_and_accounts_without_it_sign_in_by_generated_username(): void
    {
        $first = $this->postJson('/sample-alpha/students', $this->data(['mobile' => null, 'slug' => 'no-phone-one']))->assertCreated();
        $this->postJson('/sample-alpha/students', $this->data(['mobile' => '', 'slug' => 'no-phone-two']))->assertCreated();
        $this->postJson('/sample-alpha/students', $this->data(['mobile' => 'not-a-phone', 'slug' => 'bad-phone']))->assertUnprocessable()->assertJsonValidationErrors('mobile');
        $student = StudentProfile::forTenant($this->tenant)->whereSlug('no-phone-one')->firstOrFail();
        $this->assertNull($student->user->mobile);
        $this->assertNotEmpty($student->user->username);
        $this->assertSame($student->user->username, $first->json('credentials.0.username'));
        $this->assertNull($first->json('credentials.0.mobile'));
        $this->assertSame(2, User::forTenant($this->tenant)->whereNull('mobile')->count());

        $preview = $this->postJson('/sample-alpha/students/import/preview', ['file' => $this->csv("name_ar,slug\nFictional A,csv-no-phone-a\nFictional B,csv-no-phone-b\n")])->assertOk()->assertJsonPath('valid', true);
        $this->postJson('/sample-alpha/students/import/confirm', ['file' => $this->csv("name_ar,slug\nFictional A,csv-no-phone-a\nFictional B,csv-no-phone-b\n"), 'preview_token' => $preview->json('preview_token'), 'confirmed' => true])->assertCreated()->assertJsonCount(2, 'credentials');

        auth()->guard('web')->logout();
        $this->post('/sample-alpha/login', ['login_method' => 'username', 'username' => $student->user->username, 'password' => $first->json('credentials.0.password')])->assertRedirect();
        $this->assertAuthenticatedAs($student->user->fresh(), 'web');
    }

    public function test_cross_tenant_students_groups_grade_levels_and_role_escalation_are_rejected(): void
    {
        $foreign = $this->other->studentProfiles()->firstOrFail();
        $this->patchJson('/sample-alpha/students/'.$foreign->id, $this->data())->assertNotFound();
        $this->postJson('/sample-alpha/students', $this->data(['group_ids' => [$this->other->groups()->firstOrFail()->id]]))->assertUnprocessable();
        $this->postJson('/sample-alpha/students', $this->data(['grade_level_id' => $this->other->gradeLevels()->firstOrFail()->id]))->assertUnprocessable();
        $this->postJson('/sample-alpha/students', $this->data(['role' => 'owner', 'tenant_id' => $this->other->id]))->assertUnprocessable();
        $this->postJson('/sample-alpha/students/bulk', ['action' => 'archive', 'confirmed' => true, 'ids' => [$foreign->id]])->assertUnprocessable();
        $this->assertFalse($foreign->fresh()->trashed());
    }

    public function test_slug_changes_reserve_old_links_and_authorize_before_redirect(): void
    {
        $this->postJson('/sample-alpha/students', $this->data())->assertCreated();
        $student = StudentProfile::forTenant($this->tenant)->whereSlug('new-learner')->firstOrFail();
        $this->patchJson('/sample-alpha/students/'.$student->id, $this->data(['slug' => 'renamed-learner']))->assertOk();
        $this->get('/sample-alpha/new-learner')->assertRedirect('/sample-alpha/renamed-learner');
        $this->postJson('/sample-alpha/students', $this->data(['mobile' => '01098765431']))->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->postJson('/sample-alpha/students', $this->data(['mobile' => '01098765431', 'slug' => 'dashboard']))->assertUnprocessable();
        $peer = $this->tenant->studentProfiles()->where('id', '!=', $student->id)->firstOrFail()->user;
        $peer->forceFill(['must_change_password' => false])->save();
        $this->actingAs($peer)->withSession(['identity.web.version' => $peer->auth_version]);
        $this->get('/sample-alpha/new-learner')->assertNotFound();
        $this->get('/sample-alpha/renamed-learner')->assertNotFound();
    }

    public function test_archive_restore_preserves_identifiers_history_and_revokes_sessions(): void
    {
        $student = $this->tenant->studentProfiles()->firstOrFail();
        $version = $student->user->auth_version;
        $count = $student->attendanceRecords()->count();
        $this->postJson('/sample-alpha/students/'.$student->id.'/operation', ['action' => 'archive', 'confirmed' => true])->assertOk();
        $this->assertTrue($student->fresh()->trashed());
        $this->assertTrue($student->user->fresh()->trashed());
        $this->assertGreaterThan($version, $student->user->fresh()->auth_version);
        $this->assertSame($count, $student->attendanceRecords()->count());
        $this->postJson('/sample-alpha/students', $this->data(['slug' => $student->slug]))->assertUnprocessable();
        $this->postJson('/sample-alpha/students/'.$student->id.'/operation', ['action' => 'restore', 'confirmed' => true])->assertOk();
        $this->assertFalse($student->fresh()->trashed());
        $this->assertFalse($student->user->fresh()->trashed());
        $this->assertSame('active', $student->user->fresh()->status->value);
    }

    public function test_password_rotation_requires_confirmation_revokes_old_sessions_and_forces_change(): void
    {
        $student = $this->tenant->studentProfiles()->firstOrFail();
        $old = $student->user->password;
        $version = $student->user->auth_version;
        $url = '/sample-alpha/students/'.$student->id.'/operation';
        $this->postJson($url, ['action' => 'reset', 'current_password' => 'Staff-Password-123!'])->assertUnprocessable();
        $this->postJson($url, ['action' => 'reset', 'confirmed' => true, 'current_password' => 'wrong'])->assertUnprocessable();
        $response = $this->postJson($url, ['action' => 'reset', 'confirmed' => true, 'current_password' => 'Staff-Password-123!'])->assertOk();
        $account = $student->user->fresh();
        $this->assertNotSame($old, $account->password);
        $this->assertTrue(Hash::check($response->json('credentials.0.password'), $account->password));
        $this->assertSame($version + 1, $account->auth_version);
        $this->assertTrue($account->must_change_password);
        $this->actingAs($account)->withSession(['identity.web.version' => $version]);
        $this->get('/sample-alpha/'.$student->slug)->assertRedirect('/sample-alpha/login');
    }

    public function test_csv_preview_duplicate_detection_confirm_and_replay_are_transaction_safe(): void
    {
        $contents = "\xEF\xBB\xBFname_ar,mobile,slug\nFictional CSV A,01098765432,csv-one\nFictional CSV B,01098765431,csv-two\n";
        $before = $this->tenant->studentProfiles()->count();
        $preview = $this->postJson('/sample-alpha/students/import/preview', ['file' => $this->csv($contents)])->assertOk()->assertJsonPath('valid', true);
        $this->assertSame($before, $this->tenant->studentProfiles()->count());
        $this->postJson('/sample-alpha/students/import/confirm', ['file' => $this->csv($contents.'Extra,01098765430,csv-three'), 'preview_token' => $preview->json('preview_token'), 'confirmed' => true])->assertUnprocessable();
        $response = $this->postJson('/sample-alpha/students/import/confirm', ['file' => $this->csv($contents), 'preview_token' => $preview->json('preview_token'), 'confirmed' => true])->assertCreated()->assertJsonCount(2, 'credentials');
        $this->assertSame($before + 2, $this->tenant->studentProfiles()->count());
        $this->assertNotSame($response->json('credentials.0.password'), $response->json('credentials.1.password'));
        $this->postJson('/sample-alpha/students/import/confirm', ['file' => $this->csv($contents), 'preview_token' => $preview->json('preview_token'), 'confirmed' => true])->assertUnprocessable();
        $this->postJson('/sample-alpha/students/import/preview', ['file' => $this->csv("name_ar,mobile\nOne,01098765430\nTwo,+201098765430\n")])->assertOk()->assertJsonPath('valid', false);
        $this->assertSame($before + 2, $this->tenant->studentProfiles()->count());
    }

    public function test_import_conflict_rolls_back_all_rows_and_tokens_cannot_cross_workspaces(): void
    {
        $contents = "name_ar,mobile\nOne,01098765432\nTwo,01098765431\n";
        $preview = $this->postJson('/sample-alpha/students/import/preview', ['file' => $this->csv($contents)])->assertOk();
        $this->postJson('/sample-alpha/students', $this->data(['mobile' => '01098765431']))->assertCreated();
        $this->postJson('/sample-alpha/students/import/confirm', ['file' => $this->csv($contents), 'preview_token' => $preview->json('preview_token'), 'confirmed' => true])->assertUnprocessable();
        $this->assertFalse(User::forTenant($this->tenant)->where('mobile', '+201098765432')->exists());
        $admin = PlatformAdmin::firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($admin, 'admin')->withSession(['identity.admin.version' => $admin->auth_version]);
        $this->postJson('/admin/tenants/'.$this->other->id.'/students/import/confirm', ['file' => $this->csv($contents), 'preview_token' => $preview->json('preview_token'), 'confirmed' => true])->assertUnprocessable();
    }

    public function test_student_cannot_mutate_records_or_see_guardians_and_photos_are_private(): void
    {
        Storage::fake('local');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aV1cAAAAASUVORK5CYII=');
        $response = $this->postJson('/sample-alpha/students', $this->data(['guardian_name' => 'Private guardian', 'teacher_notes' => 'Staff secret', 'photo' => UploadedFile::fake()->createWithContent('photo.png', $png)]))->assertCreated();
        $student = StudentProfile::forTenant($this->tenant)->whereSlug('new-learner')->firstOrFail();
        Storage::disk('local')->assertExists($student->photo_path);
        $account = $student->user;
        $account->forceFill(['must_change_password' => false])->save();
        $this->actingAs($account)->withSession(['identity.web.version' => $account->auth_version]);
        $this->get('/sample-alpha/new-learner/account')->assertOk()->assertInertia(fn (Assert $p) => $p->missing('student.guardian_name')->missing('student.guardian_mobile')->missing('student.teacher_notes')->missing('student.photo_path')->missing('credentials'));
        $this->get('/sample-alpha/new-learner/photo')->assertOk();
        $this->postJson('/sample-alpha/students', $this->data())->assertForbidden();
        $this->patchJson('/sample-alpha/students/'.$student->id, $this->data())->assertForbidden();
        $this->postJson('/sample-alpha/students/bulk', ['action' => 'reset', 'confirmed' => true, 'ids' => [$student->id]])->assertForbidden();
        $this->assertStringNotContainsString($response->json('credentials.0.password'), $this->get('/sample-alpha/new-learner')->getContent());
    }

    public function test_search_group_grade_status_filters_and_server_pagination_use_tenant_records(): void
    {
        $group = $this->tenant->groups()->firstOrFail();
        $grade = $this->tenant->gradeLevels()->firstOrFail();
        $this->postJson('/sample-alpha/students', $this->data(['name_ar' => 'Distinct fictional search', 'grade_level_id' => $grade->id, 'group_ids' => [$group->id], 'status' => 'suspended']))->assertCreated();
        foreach (['Distinct fictional search', '01098765432', 'new-learner'] as $search) {
            $this->get('/sample-alpha/students?'.http_build_query(['search' => $search, 'status' => 'suspended', 'group' => $group->id, 'grade_level' => $grade->id]))
                ->assertOk()->assertInertia(fn (Assert $p) => $p->has('students.data', 1)->where('students.data.0.slug', 'new-learner')->where('students.total', 1));
        }
        $this->get('/sample-alpha/students?group='.$this->other->groups()->firstOrFail()->id)->assertInertia(fn (Assert $p) => $p->has('students.data', 0));
        StudentProfile::factory()->count(14)->forTenant($this->tenant)->create();
        $this->get('/sample-alpha/students')->assertInertia(fn (Assert $p) => $p->has('students.data', 15)->where('students.last_page', 2));
    }

    public function test_bulk_group_replacement_preserves_enrollment_history_and_rejects_mixed_tenants(): void
    {
        $students = $this->tenant->studentProfiles()->whereHas('enrollments')->get();
        $ids = $students->pluck('id')->all();
        $group = $this->tenant->groups()->firstOrFail();
        $this->postJson('/sample-alpha/students/bulk', ['action' => 'groups', 'confirmed' => true, 'ids' => $ids, 'group_ids' => []])->assertOk();
        foreach ($students as $student) {
            $this->assertSame(0, $student->enrollments()->whereNull('left_at')->count());
            $this->assertGreaterThan(0, $student->enrollments()->count());
        }
        $this->postJson('/sample-alpha/students/bulk', ['action' => 'groups', 'confirmed' => true, 'ids' => $ids, 'group_ids' => [$group->id]])->assertOk();
        $mixed = [...$ids, $this->other->studentProfiles()->firstOrFail()->id];
        $this->postJson('/sample-alpha/students/bulk', ['action' => 'archive', 'confirmed' => true, 'ids' => $mixed])->assertUnprocessable();
        foreach ($students as $student) {
            $this->assertFalse($student->fresh()->trashed());
            $this->assertSame(1, $student->enrollments()->whereNull('left_at')->count());
        }
    }

    public function test_admin_directory_and_explicit_management_do_not_impersonate_or_mutate_suspended_workspaces(): void
    {
        $admin = PlatformAdmin::firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($admin, 'admin')->withSession(['identity.admin.version' => $admin->auth_version]);
        $this->get('/admin/students?workspace='.$this->other->id)->assertOk()->assertInertia(fn (Assert $p) => $p->where('workspace.id', $this->other->id)
            ->where('students.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === $this->other->studentProfiles()->pluck('id')->sort()->values()->all()));
        $foreign = $this->tenant->studentProfiles()->firstOrFail();
        $this->get('/admin/tenants/'.$this->other->id.'/students/'.$foreign->id)->assertNotFound();
        $this->postJson('/admin/tenants/'.$this->other->id.'/students', $this->data())->assertCreated();
        $this->assertAuthenticatedAs($admin, 'admin');
        $this->tenant->forceFill(['status' => 'suspended'])->save();
        $this->postJson('/admin/tenants/'.$this->tenant->id.'/students', $this->data())->assertForbidden();
        $this->get('/admin/tenants/'.$this->tenant->id.'/students/'.$foreign->id)->assertOk();
        $this->tenant->delete();
        $this->get('/admin/students')->assertOk();
    }
}
