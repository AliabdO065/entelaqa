<?php

namespace Tests\Database;

use App\Models\PlatformAdmin;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UsernameLoginTest extends TestCase
{
    private Tenant $alpha;

    private Tenant $beta;

    private User $owner;

    private User $student;

    private User $foreign;

    private const PASSWORD = 'Fictional-Username-Test-123!';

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
        $this->alpha = Tenant::whereSlug('sample-alpha')->firstOrFail();
        $this->beta = Tenant::whereSlug('sample-beta')->firstOrFail();
        $this->owner = $this->alpha->owner;
        $this->student = User::forTenant($this->alpha)->whereRole('student')->firstOrFail();
        $this->foreign = User::forTenant($this->beta)->whereRole('student')->firstOrFail();
        foreach ([$this->owner, $this->student, $this->foreign] as $account) {
            $account->forceFill(['username' => $account->is($this->owner) ? 'teacher.alpha' : 'learner.alpha', 'password' => self::PASSWORD, 'must_change_password' => false])->save();
        }
        $this->foreign->forceFill(['password' => 'Independent-Beta-Password-123!'])->save();
    }

    private function asOwner(): void
    {
        $this->actingAs($this->owner, 'web')->withSession(['identity.web.version' => $this->owner->auth_version]);
    }

    public function test_teacher_and_student_can_login_with_case_normalized_usernames_and_existing_mobiles(): void
    {
        foreach ([$this->owner, $this->student] as $account) {
            $this->post('/sample-alpha/login', ['login_method' => 'username', 'username' => '  '.strtoupper($account->username).'  ', 'password' => self::PASSWORD])->assertRedirect();
            $this->assertAuthenticatedAs($account, 'web');
            $home = $account->is($this->owner) ? '/sample-alpha/dashboard' : '/sample-alpha/'.$account->studentProfile->slug;
            $this->get($home)->assertOk();
            $this->post('/sample-alpha/logout')->assertRedirect('/sample-alpha/login');
            $this->post('/sample-alpha/login', ['mobile' => $account->mobile, 'password' => self::PASSWORD])->assertRedirect();
            $this->assertAuthenticatedAs($account, 'web');
            $this->post('/sample-alpha/logout')->assertRedirect();
        }
    }

    public function test_same_username_in_two_workspaces_has_independent_credentials_and_admin_has_no_username_login(): void
    {
        $this->postJson('/sample-beta/login', ['login_method' => 'username', 'username' => 'learner.alpha', 'password' => self::PASSWORD])->assertUnprocessable()->assertJsonValidationErrors('username');
        $this->assertGuest('web');
        $this->post('/sample-beta/login', ['login_method' => 'username', 'username' => 'learner.alpha', 'password' => 'Independent-Beta-Password-123!'])->assertRedirect();
        $this->assertAuthenticatedAs($this->foreign, 'web');
        $this->post('/sample-beta/logout')->assertRedirect();
        $this->postJson('/admin/login', ['login_method' => 'username', 'username' => 'teacher.alpha', 'password' => self::PASSWORD])->assertUnprocessable()->assertJsonValidationErrors('login_method');
        $this->assertGuest('admin');
    }

    public function test_switching_mobile_and_username_cannot_bypass_the_account_rate_limit(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $field = $i % 2 ? 'mobile' : 'username';
            $this->postJson('/sample-alpha/login', ['login_method' => $field, $field => $this->student->{$field}, 'password' => 'incorrect'])->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->postJson('/sample-alpha/login', ['login_method' => 'username', 'username' => 'LEARNER.ALPHA', 'password' => self::PASSWORD])->assertStatus(429);
        $this->post('/sample-beta/login', ['login_method' => 'username', 'username' => 'learner.alpha', 'password' => 'Independent-Beta-Password-123!'])->assertRedirect();
        $this->assertAuthenticatedAs($this->foreign, 'web');
    }

    public function test_invalid_mixed_identity_and_privilege_fields_are_rejected(): void
    {
        foreach (['12numeric', 'ab', 'arabic-أ', 'contains spaces', str_repeat('a', 33)] as $username) {
            $this->postJson('/sample-alpha/login', ['login_method' => 'username', 'username' => $username, 'password' => self::PASSWORD])->assertUnprocessable()->assertJsonValidationErrors('username');
        }
        $this->postJson('/sample-alpha/login', ['login_method' => 'username', 'username' => 'learner.alpha', 'mobile' => $this->student->mobile, 'password' => self::PASSWORD])->assertUnprocessable()->assertJsonValidationErrors('mobile');
        $this->postJson('/sample-alpha/login', ['login_method' => 'username', 'username' => 'learner.alpha', 'password' => self::PASSWORD, 'tenant_id' => $this->beta->id, 'role' => 'owner'])->assertUnprocessable()->assertJsonValidationErrors(['tenant_id', 'role']);
        $this->assertGuest('web');
    }

    public function test_staff_manage_usernames_and_renaming_revokes_sessions_without_changing_password_or_profile_slug(): void
    {
        $this->asOwner();
        $data = ['name_ar' => 'Fictional username learner', 'mobile' => '+9990000007701', 'username' => ' New.Student ', 'slug' => 'username-student', 'group_ids' => []];
        $response = $this->postJson('/sample-alpha/students', $data)->assertCreated()->assertJsonPath('credentials.0.username', 'new.student');
        $profile = StudentProfile::forTenant($this->alpha)->whereSlug('username-student')->firstOrFail();
        $old = $profile->user;
        $this->assertTrue(Hash::check($response->json('credentials.0.password'), $old->password));
        $this->get('/sample-alpha/username-student')->assertInertia(fn (Assert $p) => $p->where('student.username', 'new.student')->missing('student.password'));
        $this->patchJson('/sample-alpha/students/'.$profile->id, [...$data, 'username' => 'renamed.student'])->assertOk();
        $fresh = $old->fresh();
        $this->assertSame('renamed.student', $fresh->username);
        $this->assertSame($old->password, $fresh->password);
        $this->assertSame($old->auth_version + 1, $fresh->auth_version);
        $this->assertNull($fresh->remember_token);
        $this->assertSame('username-student', $profile->fresh()->slug);
        $this->postJson('/sample-alpha/students', [...$data, 'mobile' => '+9990000007702', 'slug' => 'another-student', 'username' => 'RENAMED.STUDENT'])->assertUnprocessable()->assertJsonValidationErrors('username');
    }

    public function test_disabled_and_archived_usernames_fail_closed_and_remain_reserved(): void
    {
        $this->student->forceFill(['status' => 'suspended'])->save();
        $this->postJson('/sample-alpha/login', ['login_method' => 'username', 'username' => 'learner.alpha', 'password' => self::PASSWORD])->assertUnprocessable()->assertJsonValidationErrors('username');
        $this->student->delete();
        $this->postJson('/sample-alpha/login', ['login_method' => 'username', 'username' => 'learner.alpha', 'password' => self::PASSWORD])->assertUnprocessable();
        $this->asOwner();
        $this->postJson('/sample-alpha/students', ['name_ar' => 'Fictional replacement', 'mobile' => '+9990000007703', 'username' => 'learner.alpha'])->assertUnprocessable()->assertJsonValidationErrors('username');
    }

    public function test_students_and_other_owners_cannot_change_account_usernames(): void
    {
        $this->asOwner();
        $profile = $this->foreign->studentProfile;
        $this->patchJson('/sample-alpha/students/'.$profile->id, ['username' => 'stolen.account'])->assertNotFound();
        $this->patchJson('/sample-alpha/settings', ['username' => 'self.escalation'])->assertUnprocessable()->assertJsonValidationErrors('username');
        $this->actingAs($this->student, 'web')->withSession(['identity.web.version' => $this->student->auth_version]);
        $this->patchJson('/sample-alpha/students/'.$this->student->studentProfile->id, ['username' => 'self.escalation'])->assertForbidden();
        $this->putJson('/sample-alpha/change-password', ['current_password' => self::PASSWORD, 'password' => 'Replacement-Password-123!', 'password_confirmation' => 'Replacement-Password-123!', 'username' => 'self.escalation'])->assertUnprocessable()->assertJsonValidationErrors('username');
        $this->assertSame('learner.alpha', $this->student->fresh()->username);
        $this->assertSame('learner.alpha', $this->foreign->fresh()->username);
    }

    public function test_csv_detects_case_normalized_duplicates_and_returns_explicit_or_generated_usernames(): void
    {
        $this->asOwner();
        $duplicate = UploadedFile::fake()->createWithContent('duplicate.csv', "name_ar,mobile,username\nLearner A,+9990000007711,Import.One\nLearner B,+9990000007712,import.one\n");
        $this->post('/sample-alpha/students/import/preview', ['file' => $duplicate], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('valid', false);
        $valid = UploadedFile::fake()->createWithContent('valid.csv', "name_ar,mobile,username\nLearner A,+9990000007711,Import.One\nLearner B,+9990000007712,\n");
        $preview = $this->post('/sample-alpha/students/import/preview', ['file' => $valid], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('valid', true);
        $response = $this->post('/sample-alpha/students/import/confirm', ['file' => $valid, 'preview_token' => $preview->json('preview_token'), 'confirmed' => true], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('credentials.0.username', 'import.one');
        $this->assertMatchesRegularExpression('/^student-[a-f0-9]{16}$/', $response->json('credentials.1.username'));
        $this->assertDatabaseHas('users', ['tenant_id' => $this->alpha->id, 'username' => 'import.one']);
    }

    public function test_database_enforces_tenant_username_uniqueness(): void
    {
        $other = User::forTenant($this->alpha)->where('id', '!=', $this->student->id)->firstOrFail();
        $this->expectException(QueryException::class);
        DB::table('users')->where('id', $other->id)->update(['username' => $this->student->username]);
    }

    public function test_admin_can_set_owner_username_without_exposing_it_on_public_pages(): void
    {
        $admin = PlatformAdmin::firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($admin, 'admin')->withSession(['identity.admin.version' => $admin->auth_version]);
        $data = ['name_ar' => $this->alpha->name_ar, 'name_en' => $this->alpha->name_en, 'owner_name_ar' => $this->owner->name_ar, 'owner_name_en' => $this->owner->name_en,
            'mobile' => $this->owner->mobile, 'username' => 'New.Teacher', 'slug' => $this->alpha->slug, 'status' => 'active', 'owner_status' => 'active', 'published' => true, 'specializations' => [], 'public_grade_levels' => []];
        $version = $this->owner->auth_version;
        $this->patchJson('/admin/tenants/'.$this->alpha->id, $data)->assertOk();
        $this->assertSame('new.teacher', $this->owner->fresh()->username);
        $this->assertSame($version + 1, $this->owner->fresh()->auth_version);
        $this->patchJson('/admin/tenants/'.$this->alpha->id, [...$data, 'username' => $this->student->username])->assertUnprocessable()->assertJsonValidationErrors('username');
        Auth::forgetGuards();
        $this->get('/sample-alpha')->assertOk()->assertDontSee('new.teacher');
        $this->get('/sample-alpha/login')->assertOk()->assertDontSee('new.teacher');
    }
}
