<?php

namespace Tests\Database;

use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\TenantSlug;
use App\Models\User;
use Database\Seeders\InitialTeacherWorkspaceSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TeacherManagementTest extends TestCase
{
    private PlatformAdmin $admin;

    private Tenant $alpha;

    private Tenant $beta;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_MYSQL_SCHEMA_TESTS') !== '1') {
            $this->markTestSkipped('Requires an owned disposable MySQL schema.');
        }
        $this->assertMatchesRegularExpression('/^othtas_schema_test_[a-z0-9_]+$/', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        config(['hashing.bcrypt.rounds' => 4]);
        $this->admin = PlatformAdmin::firstOrFail();
        $this->admin->forceFill(['must_change_password' => false])->save();
        $this->alpha = Tenant::whereSlug('sample-alpha')->firstOrFail();
        $this->beta = Tenant::whereSlug('sample-beta')->firstOrFail();
    }

    private function admin(): void
    {
        $this->actingAs($this->admin, 'admin')->withSession(['identity.admin.version' => $this->admin->auth_version]);
    }

    private function teacher(Tenant $tenant): User
    {
        $owner = $tenant->owner;
        $owner->forceFill(['must_change_password' => false])->save();
        $this->actingAs($owner, 'web')->withSession(['identity.web.version' => $owner->auth_version]);

        return $owner;
    }

    private function data(?Tenant $tenant = null): array
    {
        return ['name_ar' => 'مساحة تعليمية', 'name_en' => 'Learning Space', 'owner_name_ar' => 'معلّم', 'owner_name_en' => 'Teacher',
            'mobile' => '01012345678', 'email' => 'teacher@example.test', 'slug' => $tenant?->slug ?? 'new-school',
            'status' => 'active', 'owner_status' => 'active', 'published' => true,
            'bio_ar' => 'نبذة معلّم', 'bio_en' => 'Teacher biography', 'headline_ar' => 'مساحة التعلم', 'headline_en' => 'A learning space',
            'specializations' => [['ar' => 'رياضيات', 'en' => 'Mathematics']], 'public_grade_levels' => [['ar' => 'الثانوي', 'en' => 'Secondary']]];
    }

    private function profile(): array
    {
        return array_diff_key($this->data(), array_flip(['slug', 'mobile', 'email', 'status', 'owner_status', 'owner_name_ar', 'owner_name_en']));
    }

    public function test_admin_creates_tenant_owner_and_private_one_time_credentials_atomically(): void
    {
        $this->admin();
        $hash = $this->admin->password;
        $response = $this->postJson('/admin/tenants', $this->data())->assertCreated()->assertJsonPath('credentials.mobile', '+201012345678');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $tenant = Tenant::whereSlug('new-school')->firstOrFail();
        $owner = $tenant->owner;
        $this->assertTrue(Hash::check($response->json('credentials.password'), $owner->password));
        $this->assertTrue($owner->must_change_password);
        $this->assertSame('owner', $owner->role->value);
        $this->assertSame($hash, $this->admin->fresh()->password);
        $this->assertDatabaseHas('tenant_slugs', ['slug' => 'new-school', 'tenant_id' => $tenant->id]);
        $this->assertDatabaseHas('activity_logs', ['tenant_id' => $tenant->id, 'action' => 'workspace.created']);
        $this->get('/admin/teachers')->assertInertia(fn (Assert $p) => $p->component('TeacherManagement')->missing('credentials')->missing('password'));
    }

    public function test_invalid_or_duplicate_slug_never_leaves_partial_accounts(): void
    {
        $this->admin();
        $before = User::count();
        foreach (['sample-alpha', 'admin', 'Bad-Slug', 'aa'] as $slug) {
            $this->postJson('/admin/tenants', [...$this->data(), 'slug' => $slug])->assertUnprocessable()->assertJsonValidationErrors('slug');
        }
        $this->postJson('/admin/tenants', [...$this->data(), 'email' => 'invalid'])->assertUnprocessable();
        $this->assertSame($before, User::count());
        $this->assertFalse(Tenant::whereSlug('new-school')->exists());
    }

    public function test_owner_updates_public_profile_but_not_identity_status_or_other_tenants(): void
    {
        $this->teacher($this->alpha);
        $this->patchJson('/sample-alpha/settings', [...$this->profile(), 'public_contact_phone' => '+201112345678'])->assertOk();
        $this->assertSame('Learning Space', $this->alpha->fresh()->name_en);
        $this->assertNotSame('Learning Space', $this->beta->fresh()->name_en);
        foreach (['slug' => 'stolen-slug', 'tenant_id' => $this->beta->id, 'role' => 'admin', 'status' => 'active', 'mobile' => '01012345678'] as $key => $value) {
            $this->patchJson('/sample-alpha/settings', [...$this->profile(), $key => $value])->assertUnprocessable()->assertJsonValidationErrors($key);
        }
        $this->patchJson('/sample-beta/settings', $this->profile())->assertNotFound();
        $this->patchJson('/admin/tenants/'.$this->beta->id, $this->data($this->beta))->assertRedirect('/admin/login');
        $this->get('/sample-beta/groups')->assertNotFound();
        $this->get('/sample-alpha')->assertInertia(fn (Assert $p) => $p->component('TeacherPublic')->where('teacher.displayName.en', 'Learning Space')->where('teacher.subjects.0.en', 'Mathematics')->where('teacher.contactPhone', '+201112345678')->missing('teacher.owner')->missing('teacher.email')->missing('teacher.mobile'));
    }

    public function test_student_cannot_manage_workspace_or_create_a_teacher(): void
    {
        $student = User::forTenant($this->alpha)->whereRole('student')->firstOrFail();
        $student->forceFill(['must_change_password' => false])->save();
        $this->actingAs($student, 'web')->withSession(['identity.web.version' => $student->auth_version]);
        $this->get('/sample-alpha/settings')->assertForbidden();
        $this->patchJson('/sample-alpha/settings', $this->profile())->assertForbidden();
        $this->postJson('/admin/tenants', $this->data())->assertRedirect('/admin/login');
    }

    public function test_slug_changes_reserve_old_names_and_redirect_only_safe_requests(): void
    {
        $this->admin();
        $this->patchJson('/admin/tenants/'.$this->alpha->id, [...$this->data($this->alpha), 'slug' => 'renamed-school'])->assertOk();
        $this->get('/sample-alpha')->assertRedirect('/renamed-school')->assertStatus(301);
        $this->get('/sample-alpha/login?password=never-forward')->assertRedirect('/renamed-school/login');
        $this->postJson('/sample-alpha/login', ['mobile' => '01012345678', 'password' => 'invalid'])->assertNotFound();
        $this->postJson('/admin/tenants', [...$this->data(), 'slug' => 'sample-alpha'])->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->assertSame($this->alpha->id, TenantSlug::whereSlug('sample-alpha')->firstOrFail()->tenant_id);
        $this->teacher($this->beta);
        $this->get('/sample-alpha/dashboard')->assertNotFound();
    }

    public function test_suspension_archive_restore_and_session_revocation_preserve_records(): void
    {
        $this->admin();
        $user = $this->alpha->owner;
        $version = $user->auth_version;
        $students = $this->alpha->studentProfiles()->count();
        $this->post('/admin/tenants/'.$this->alpha->id.'/lifecycle', ['action' => 'suspend'])->assertRedirect();
        $this->assertGreaterThan($version, $user->fresh()->auth_version);
        $this->get('/sample-alpha/login')->assertNotFound();
        $this->get('/sample-alpha')->assertNotFound();
        $this->get('/admin/tenants/'.$this->alpha->id)->assertOk();
        $this->post('/admin/tenants/'.$this->alpha->id.'/lifecycle', ['action' => 'reactivate'])->assertRedirect();
        $this->get('/sample-alpha/login')->assertOk();
        $this->delete('/admin/tenants/'.$this->alpha->id)->assertRedirect();
        $this->assertTrue($this->alpha->fresh()->trashed());
        $this->patchJson('/admin/tenants/'.$this->alpha->id, $this->data($this->alpha))->assertForbidden();
        $this->post('/admin/tenants/'.$this->alpha->id.'/restore')->assertRedirect();
        $this->assertFalse($this->alpha->fresh()->trashed());
        $this->assertSame($students, $this->alpha->studentProfiles()->count());
        $this->assertSame('active', $this->alpha->fresh()->status->value);
    }

    public function test_admin_management_does_not_impersonate_owner_and_collections_are_scoped(): void
    {
        $this->admin();
        $this->get('/admin/tenants/'.$this->beta->id.'/manage/groups')->assertOk()->assertInertia(fn (Assert $p) => $p->where('workspace.id', $this->beta->id)->where('management.admin', true)
            ->where('records.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === $this->beta->groups()->pluck('id')->sort()->values()->all()));
        $this->assertGuest('web');
        $this->get('/sample-beta/dashboard')->assertRedirect('/sample-beta/login');
        $this->get('/admin/teachers?search=sample-alpha&status=active')->assertInertia(fn (Assert $p) => $p->has('workspaces.data', 1)->where('workspaces.data.0.id', $this->alpha->id));
    }

    public function test_avatar_is_validated_stored_privately_and_only_published_through_controlled_route(): void
    {
        Storage::fake('local');
        $this->admin();
        $bad = UploadedFile::fake()->create('evil.svg', 2, 'image/svg+xml');
        $this->postJson('/admin/tenants', [...$this->data(), 'avatar' => $bad])->assertUnprocessable()->assertJsonValidationErrors('avatar');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aV1cAAAAASUVORK5CYII=');
        $file = UploadedFile::fake()->createWithContent('avatar.png', $png);
        $this->post('/admin/tenants', [...$this->data(), 'avatar' => $file], ['Accept' => 'application/json'])->assertCreated();
        $tenant = Tenant::whereSlug('new-school')->firstOrFail();
        Storage::disk('local')->assertExists($tenant->avatar_path);
        $this->get('/assets/teachers/new-school/avatar')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->post('/admin/tenants/'.$tenant->id.'/lifecycle', ['action' => 'suspend'])->assertRedirect();
        $this->get('/assets/teachers/new-school/avatar')->assertNotFound();
    }

    public function test_directory_paginates_on_the_server_and_optional_seed_is_idempotent(): void
    {
        $this->admin();
        foreach (range(1, 12) as $number) {
            $tenant = Tenant::factory()->create(['slug' => 'directory-'.$number]);
            User::factory()->forTenant($tenant)->owner()->create();
        }
        $this->get('/admin/teachers')->assertInertia(fn (Assert $p) => $p->has('workspaces.data', 12)->where('workspaces.last_page', 2));
        config(['initial-workspace.enabled' => true, 'initial-workspace.admin_mobile' => '', 'initial-admin.mobile' => $this->admin->mobile, 'initial-workspace.password' => 'Independent-Seed-Password-123!', 'marketing.featured_teacher' => 'seeded-first', 'marketing.teachers.seeded-first' => config('marketing.teachers.physics-studio')]);
        $this->seed(InitialTeacherWorkspaceSeeder::class);
        $owner = Tenant::whereSlug('seeded-first')->firstOrFail()->owner;
        $original = $owner->password;
        $this->assertTrue(Hash::check('Independent-Seed-Password-123!', $original));
        $this->seed(InitialTeacherWorkspaceSeeder::class);
        $this->assertSame($original, $owner->fresh()->password);
    }

    public function test_every_teacher_collection_is_scoped_and_another_workspace_cannot_be_opened(): void
    {
        $this->teacher($this->alpha);
        foreach (['students' => $this->alpha->studentProfiles(), 'groups' => $this->alpha->groups(), 'sessions' => $this->alpha->classSessions(),
            'exams' => $this->alpha->assessments(), 'grades' => $this->alpha->assessments(), 'tasks' => $this->alpha->tasks()] as $path => $query) {
            $ids = $query->pluck('id')->sort()->values()->all();
            $property = $path === 'students' ? 'students.data' : ($path === 'tasks' ? 'tasks.data' : (in_array($path, ['exams', 'grades'], true) ? 'exams.data' : 'records.data'));
            // Sample lessons are fixed in November; don't let the wall-clock month hide them.
            $this->get('/sample-alpha/'.$path.($path === 'sessions' ? '?month=2026-11' : ''))->assertOk()->assertInertia(fn (Assert $p) => $p->where($property, fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === $ids));
            $this->get('/sample-beta/'.$path)->assertNotFound();
        }
    }

    public function test_workspace_creation_requires_real_csrf_protection(): void
    {
        $this->admin();
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->postJson('/admin/tenants', $this->data())->assertStatus(419);
        $this->assertFalse(Tenant::whereSlug('new-school')->exists());
        $this->withSession(['_token' => 'workspace-csrf-token'])->postJson('/admin/tenants', [...$this->data(), '_token' => 'workspace-csrf-token'])->assertCreated();
    }
}
