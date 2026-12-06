<?php

namespace Tests\Database;

use App\Enums\AccountRole;
use App\Models\PlatformAdmin;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PhoneNumber;
use Database\Seeders\InitialSuperAdminSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    private Tenant $alpha;

    private Tenant $beta;

    private User $student;

    private User $other;

    private User $owner;

    private PlatformAdmin $admin;

    private const PASSWORD = 'Only-Test-Password-123!';

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_MYSQL_SCHEMA_TESTS') !== '1') {
            $this->markTestSkipped('Requires the owned disposable MySQL database from scripts/verify-schema.php.');
        }
        $this->assertMatchesRegularExpression('/^othtas_schema_test_[a-z0-9_]+$/', DB::connection()->getDatabaseName());
        $this->assertSame('mysql', DB::connection()->getDriverName());
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        config(['hashing.bcrypt.rounds' => 4]);
        $this->alpha = Tenant::whereSlug('sample-alpha')->firstOrFail();
        $this->beta = Tenant::whereSlug('sample-beta')->firstOrFail();
        $this->student = User::forTenant($this->alpha)->whereRole('student')->firstOrFail();
        $this->other = User::forTenant($this->beta)->whereRole('student')->firstOrFail();
        $this->owner = User::forTenant($this->alpha)->whereRole('owner')->firstOrFail();
        $this->admin = PlatformAdmin::firstOrFail();
        foreach ([$this->student, $this->other] as $student) {
            $student->forceFill(['mobile' => '01012345678', 'password' => self::PASSWORD, 'must_change_password' => false])->save();
        }
        foreach ([$this->owner, $this->admin] as $account) {
            $account->forceFill(['mobile' => '+447700900123', 'password' => self::PASSWORD, 'must_change_password' => false])->save();
        }
    }

    private function login(User|PlatformAdmin $account, ?string $password = null): void
    {
        $url = $account instanceof PlatformAdmin ? '/admin/login' : '/'.$account->tenant->slug.'/login';
        $this->post($url, ['mobile' => $account->mobile, 'password' => $password ?? self::PASSWORD])->assertRedirect();
    }

    public function test_phone_normalization_handles_egypt_arabic_persian_and_international_syntax(): void
    {
        foreach (['010 1234 5678', '٠١٠١٢٣٤٥٦٧٨', '۰۱۰۱۲۳۴۵۶۷۸', '+20 (10) 1234-5678', '00201012345678'] as $phone) {
            $this->assertSame('+201012345678', PhoneNumber::normalize($phone));
        }
        $this->assertSame('+447700900123', PhoneNumber::normalize('0044 7700 900123'));
        foreach (['abc01012345678', '+2001012345678', '+201312345678', '010123', '+00012345678', '++447700900123', ['01012345678']] as $invalid) {
            $this->assertNull(PhoneNumber::normalize($invalid));
        }
        $this->assertSame('+201012345678', $this->student->fresh()->mobile);
    }

    public function test_duplicate_phones_have_independent_tenant_credentials_and_profiles(): void
    {
        $this->other->forceFill(['password' => 'Different-Beta-Password-321!'])->save();
        $this->login($this->student);
        $this->assertAuthenticatedAs($this->student, 'web');
        $this->post('/sample-alpha/logout')->assertRedirect('/sample-alpha/login');
        $this->post('/sample-beta/login', ['mobile' => '01012345678', 'password' => self::PASSWORD])->assertSessionHasErrors('mobile');
        $this->assertGuest('web');
        $this->login($this->other, 'Different-Beta-Password-321!');
        $this->assertAuthenticatedAs($this->other, 'web');
    }

    public function test_wrong_tenant_credentials_cannot_log_in(): void
    {
        $this->other->forceFill(['mobile' => '+201112345678'])->save();
        $this->post('/sample-beta/login', ['mobile' => $this->student->mobile, 'password' => self::PASSWORD])->assertSessionHasErrors('mobile');
        $this->assertGuest('web');
    }

    public function test_guest_redirects_before_private_binding_or_props(): void
    {
        foreach (['/sample-alpha/dashboard', '/sample-alpha/unknown-student', '/sample-alpha/unknown-student/grades/99999'] as $url) {
            $this->get($url)->assertRedirect('/sample-alpha/login')->assertDontSee($this->student->name_en);
        }
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_public_registration_and_recovery_routes_do_not_exist(): void
    {
        foreach (['/register', '/registration', '/forgot-password', '/reset-password', '/admin/register', '/sample-alpha/register', '/sample-alpha/forgot-password'] as $url) {
            $this->get($url)->assertNotFound();
            $this->post($url, [])->assertNotFound();
        }
    }

    public function test_login_branding_is_allowlisted_and_unpublished_active_tenant_can_login(): void
    {
        $this->alpha->forceFill(['published_at' => null])->save();
        $this->get('/sample-alpha/login')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertInertia(fn (Assert $p) => $p->component('PublicLogin')->where('teacher.slug', 'sample-alpha')
                ->where('teacher.hasPublicPage', false)->where('action', '/sample-alpha/login')
                ->missing('teacher.users')->missing('teacher.password')->missing('auth'));
        foreach (['missing-tenant', 'Physics-Studio', 'ab', str_repeat('a', 65)] as $slug) {
            $this->get('/'.$slug.'/login')->assertNotFound();
        }
    }

    public function test_student_can_only_read_own_profile_and_features(): void
    {
        $this->login($this->student);
        $own = $this->student->studentProfile;
        $base = '/sample-alpha/'.$own->slug;
        $this->get($base)->assertOk()->assertInertia(fn (Assert $p) => $p->where('student.id', $own->id)
            ->missing('student.teacher_notes')->missing('student.user')->missing('student.guardian_mobile')->missing('auth'));
        foreach (['grades', 'attendance', 'tasks', 'exams'] as $section) {
            $this->get($base.'/'.$section)->assertOk()->assertDontSee('teacher_notes')->assertDontSee('is_correct')->assertDontSee('grading_notes');
        }
        $peer = StudentProfile::forTenant($this->alpha)->where('user_id', '!=', $this->student->id)->firstOrFail();
        $this->get('/sample-alpha/'.$peer->slug)->assertNotFound();
        $this->get('/sample-beta/'.$this->other->studentProfile->slug)->assertNotFound();
        $this->get('/sample-alpha/dashboard')->assertRedirect('/sample-alpha/'.$this->student->studentProfile->slug);
        $this->get('/sample-alpha/students')->assertForbidden();
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_owner_queries_and_nested_results_cannot_cross_tenants_or_students(): void
    {
        $this->login($this->owner);
        $this->get('/sample-alpha/dashboard')->assertOk()->assertInertia(fn (Assert $p) => $p->where('workspace.id', $this->alpha->id)->where('counts.students', StudentProfile::forTenant($this->alpha)->count()));
        $this->get('/sample-alpha/students')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('students.data', fn ($data) => collect($data)->pluck('id')->sort()->values()->all() === StudentProfile::forTenant($this->alpha)->pluck('id')->sort()->values()->all()));
        $this->get('/sample-beta/dashboard')->assertNotFound();
        $this->get('/sample-alpha/'.$this->student->studentProfile->slug)->assertOk();
        $betaResult = $this->other->studentProfile->assessmentResults()->firstOrFail();
        $ownResult = $this->student->studentProfile->assessmentResults()->firstOrFail();
        $ownResult->forceFill(['published_at' => null])->save();
        $this->get('/sample-alpha/'.$this->student->studentProfile->slug.'/grades/'.$ownResult->id)->assertOk();
        $this->get('/sample-alpha/'.$this->student->studentProfile->slug.'/grades/'.$betaResult->id)->assertNotFound();
        $this->put('/sample-beta/change-password', ['current_password' => self::PASSWORD, 'password' => 'Changed-Password-987!', 'password_confirmation' => 'Changed-Password-987!'])->assertNotFound();
        $this->assertTrue(Hash::check(self::PASSWORD, $this->owner->fresh()->password));
        $this->assertTrue(Hash::check(self::PASSWORD, $this->other->fresh()->password));
    }

    public function test_nested_result_visibility_requires_own_student_and_both_release_timestamps(): void
    {
        $this->login($this->student);
        $profile = $this->student->studentProfile;
        $result = $profile->assessmentResults()->firstOrFail();
        $result->forceFill(['published_at' => now()->subMinute()])->save();
        $result->assessment->forceFill(['results_published_at' => now()->subMinute()])->save();
        $url = '/sample-alpha/'.$profile->slug.'/grades/'.$result->id;
        $this->get($url)->assertOk();
        $result->forceFill(['published_at' => null])->save();
        $this->get($url)->assertNotFound();
        $this->get('/sample-alpha/'.$profile->slug.'/grades')->assertInertia(fn (Assert $p) => $p->where('records.data', []));
        $result->forceFill(['published_at' => now()->subMinute()])->save();
        $result->assessment->forceFill(['results_published_at' => now()->addDay()])->save();
        $this->get($url)->assertNotFound();
        $peer = StudentProfile::forTenant($this->alpha)->where('user_id', '!=', $this->student->id)->firstOrFail();
        $this->get('/sample-alpha/'.$peer->slug.'/grades/'.$result->id)->assertNotFound();
    }

    public function test_role_and_tenant_escalation_is_rejected_and_mass_assignment_is_guarded(): void
    {
        $this->post('/sample-alpha/login', ['mobile' => $this->student->mobile, 'password' => self::PASSWORD, 'role' => 'owner', 'tenant_id' => $this->beta->id])->assertSessionHasErrors(['role', 'tenant_id']);
        $this->assertGuest();
        $this->login($this->student);
        $this->put('/sample-alpha/change-password', ['current_password' => self::PASSWORD, 'password' => 'Changed-Password-987!', 'password_confirmation' => 'Changed-Password-987!', 'role' => 'owner', 'tenant_id' => $this->beta->id, 'user_id' => $this->other->id])->assertSessionHasErrors(['role', 'tenant_id', 'user_id']);
        $this->student->fill(['role' => 'owner', 'tenant_id' => $this->beta->id]);
        $this->assertSame(AccountRole::Student, $this->student->role);
        $this->assertSame($this->alpha->id, $this->student->tenant_id);
        $this->assertTrue(Hash::check(self::PASSWORD, $this->student->fresh()->password));
    }

    public function test_login_is_throttled_and_does_not_disclose_account_existence(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $response = $this->post('/sample-alpha/login', ['mobile' => $this->student->mobile, 'password' => 'Wrong-Password']);
            $response->assertSessionHasErrors('mobile');
        }
        $response->assertSessionHas('errors', fn ($errors) => $errors->first('mobile') === __('identity.failed'));
        $this->postJson('/sample-alpha/login', ['mobile' => $this->student->mobile, 'password' => self::PASSWORD])->assertStatus(429);
        // A different tenant has an independent account limiter.
        $this->login($this->other);
        $this->assertAuthenticatedAs($this->other);
    }

    public function test_disabled_or_archived_accounts_and_tenants_fail_closed(): void
    {
        $this->student->forceFill(['status' => 'suspended'])->save();
        $this->post('/sample-alpha/login', ['mobile' => $this->student->mobile, 'password' => self::PASSWORD])->assertSessionHasErrors('mobile');
        $this->student->forceFill(['status' => 'active'])->save();
        $this->login($this->student);
        $this->student->forceFill(['status' => 'suspended'])->save();
        Auth::forgetGuards();
        $this->get('/sample-alpha/'.$this->student->studentProfile->slug)->assertRedirect('/sample-alpha/login');
        $this->assertGuest('web');
        $this->alpha->forceFill(['status' => 'suspended'])->save();
        $this->get('/sample-alpha/login')->assertNotFound();
        $this->post('/sample-alpha/login', ['mobile' => $this->student->mobile, 'password' => self::PASSWORD])->assertNotFound();
        $this->alpha->forceFill(['status' => 'active'])->save();
        $this->student->delete();
        $this->post('/sample-alpha/login', ['mobile' => $this->student->mobile, 'password' => self::PASSWORD])->assertSessionHasErrors('mobile');
    }

    public function test_forced_password_change_rotates_session_and_revokes_old_versions(): void
    {
        $this->student->forceFill(['must_change_password' => true])->save();
        $oldId = $this->app['session']->getId();
        $this->post('/sample-alpha/login', ['mobile' => $this->student->mobile, 'password' => self::PASSWORD])->assertRedirect('/sample-alpha/change-password');
        $this->assertNotSame($oldId, $this->app['session']->getId());
        $this->get('/sample-alpha/'.$this->student->studentProfile->slug)->assertRedirect('/sample-alpha/change-password');
        $this->get('/sample-alpha/change-password')->assertOk();
        $this->put('/sample-alpha/change-password', ['current_password' => 'Wrong', 'password' => 'Changed-Password-987!', 'password_confirmation' => 'Changed-Password-987!'])->assertSessionHasErrors('current_password');
        $this->put('/sample-alpha/change-password', ['current_password' => self::PASSWORD, 'password' => 'Changed-Password-987!', 'password_confirmation' => 'Changed-Password-987!'])->assertRedirect('/sample-alpha/'.$this->student->studentProfile->slug);
        $fresh = $this->student->fresh();
        $this->assertFalse($fresh->must_change_password);
        $this->assertTrue(Hash::check('Changed-Password-987!', $fresh->password));
        $this->assertSame(2, $fresh->auth_version);
        $this->assertDatabaseHas('activity_logs', ['actor_user_id' => $fresh->id, 'action' => 'account.password_changed']);
        $this->withSession(['identity.web.version' => 1]);
        Auth::forgetGuards();
        $this->get('/sample-alpha/'.$fresh->studentProfile->slug)->assertRedirect('/sample-alpha/login');
    }

    public function test_switching_tenants_requires_explicit_logout_and_intended_redirects_are_ignored(): void
    {
        $this->withSession(['url.intended' => 'https://evil.example/steal']);
        $this->post('/sample-alpha/login', ['mobile' => $this->student->mobile, 'password' => self::PASSWORD])->assertRedirect('/sample-alpha/'.$this->student->studentProfile->slug);
        $this->post('/sample-beta/login', ['mobile' => $this->other->mobile, 'password' => self::PASSWORD])->assertSessionHasErrors('mobile');
        $this->assertAuthenticatedAs($this->student);
        $this->get('/sample-beta/login')->assertInertia(fn (Assert $p) => $p->where('switchLogoutUrl', '/sample-alpha/logout'));
        $this->post('/sample-beta/logout')->assertNotFound();
        $this->assertAuthenticatedAs($this->student);
    }

    public function test_admin_guard_is_independent_and_admin_reads_use_explicit_scoped_routes(): void
    {
        $this->login($this->student);
        $this->login($this->admin);
        $this->assertAuthenticatedAs($this->admin, 'admin');
        $this->assertAuthenticatedAs($this->student, 'web');
        $this->get('/admin')->assertOk();
        $this->get('/admin/tenants/'.$this->beta->id)->assertOk();
        $this->get('/admin/tenants/'.$this->beta->id.'/students/'.$this->other->studentProfile->id)->assertOk();
        $this->get('/admin/tenants/'.$this->alpha->id.'/students/'.$this->other->studentProfile->id)->assertNotFound();
        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->assertGuest('admin');
        $this->assertAuthenticatedAs($this->student, 'web');
        $this->login($this->admin);
        $this->post('/sample-alpha/logout')->assertRedirect('/sample-alpha/login');
        $this->assertGuest('web');
        $this->assertAuthenticatedAs($this->admin, 'admin');
        $this->get('/sample-alpha/dashboard')->assertRedirect('/sample-alpha/login');
    }

    public function test_admin_forced_password_change_and_version_revocation(): void
    {
        $this->admin->forceFill(['must_change_password' => true])->save();
        $this->post('/admin/login', ['mobile' => $this->admin->mobile, 'password' => self::PASSWORD])->assertRedirect('/admin/change-password');
        $this->get('/admin')->assertRedirect('/admin/change-password');
        $this->put('/admin/change-password', ['current_password' => self::PASSWORD, 'password' => 'Changed-Password-987!', 'password_confirmation' => 'Changed-Password-987!'])->assertRedirect('/admin');
        $this->assertDatabaseHas('platform_activity_logs', ['actor_admin_id' => $this->admin->id, 'action' => 'account.password_changed']);
        $this->withSession(['identity.admin.version' => 1]);
        Auth::forgetGuards();
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_tenant_credentials_cannot_authenticate_the_admin_provider(): void
    {
        $this->post('/admin/login', ['mobile' => $this->student->mobile, 'password' => self::PASSWORD])->assertSessionHasErrors('mobile');
        $this->assertGuest('admin');
        $this->assertGuest('web');
        $this->admin->forceFill(['status' => 'suspended'])->save();
        $this->post('/admin/login', ['mobile' => $this->admin->mobile, 'password' => self::PASSWORD])->assertSessionHasErrors('mobile');
        $this->assertGuest('admin');
    }

    public function test_oversized_and_nul_passwords_are_rejected_before_bcrypt(): void
    {
        foreach ([str_repeat('A', 73), "Password\0WithNul"] as $invalid) {
            $this->post('/sample-alpha/login', ['mobile' => $this->student->mobile, 'password' => $invalid])->assertSessionHasErrors('password');
        }
        $this->assertGuest('web');
    }

    public function test_csrf_missing_token_is_rejected_and_valid_token_allows_login(): void
    {
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $credentials = ['mobile' => $this->student->mobile, 'password' => self::PASSWORD];
        $this->post('/sample-alpha/login', $credentials)->assertStatus(419);
        $this->assertGuest('web');
        $this->withSession(['_token' => 'test-csrf-token'])->post('/sample-alpha/login', [...$credentials, '_token' => 'test-csrf-token'])->assertRedirect();
        $this->assertAuthenticatedAs($this->student, 'web');
    }

    public function test_seeder_never_overwrites_existing_admin_and_rejects_missing_secrets(): void
    {
        $original = $this->admin->fresh()->password;
        config(['initial-admin' => ['mobile' => $this->admin->mobile, 'password' => 'Secure-Test-Seed-Password-123!', 'name_ar' => 'Test admin', 'name_en' => 'Test admin']]);
        $this->seed(InitialSuperAdminSeeder::class);
        $this->assertSame($original, $this->admin->fresh()->password);
        config(['initial-admin.password' => null]);
        $this->expectException(\RuntimeException::class);
        $this->seed(InitialSuperAdminSeeder::class);
    }
}
