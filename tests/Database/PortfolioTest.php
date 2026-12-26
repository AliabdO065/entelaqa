<?php

namespace Tests\Database;

use App\Models\Portfolio;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\PortfolioPolicy;
use App\Support\PortfolioWorkspaceSettings;
use App\Support\PublicPortfolio;
use App\Support\WorkspaceBrand;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PortfolioTest extends TestCase
{
    private Tenant $tenant;

    private User $owner;

    private array $students = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_MYSQL_SCHEMA_TESTS') !== '1') {
            $this->markTestSkipped('Disposable MySQL required.');
        }
        $this->assertMatchesRegularExpression('/^othtas_schema_test_[a-z0-9_]+$/', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        config(['hashing.bcrypt.rounds' => 4]);
        $this->tenant = Tenant::factory()->create(['slug' => 'portfolio-test', 'published_at' => now()->subMinute()]);
        $this->owner = User::factory()->forTenant($this->tenant)->owner()->create();
        foreach ([1, 2] as $i) {
            $user = User::factory()->forTenant($this->tenant)->create();
            StudentProfile::factory()->forTenant($this->tenant)->create(['user_id' => $user->id, 'slug' => 'person-'.$i]);
            $this->students[] = $user;
        }
        $this->login($this->students[0]);
    }

    private function login(User $user): void
    {
        $user->refresh();
        $user->forceFill(['must_change_password' => false])->save();
        $this->actingAs($user, 'web')->withSession(['identity.web.version' => $user->auth_version]);
    }

    private function data(array $extra = []): array
    {
        return [...['handle' => 'fictional-creator', 'name_ar' => 'اسم عام اختياري', 'name_en' => 'Chosen public name', 'headline_ar' => 'مصمم ومتعلم', 'headline_en' => 'Designer and learner', 'bio_ar' => 'نبذة اختار نشرها بنفسي.', 'bio_en' => 'About text explicitly chosen for publication.', 'skills' => [['ar' => 'تصميم', 'en' => 'Design']], 'services' => [['title' => ['ar' => 'تصميم واجهات', 'en' => 'Interface design'], 'description' => ['ar' => 'تفاصيل ما أقدمه.', 'en' => 'What I offer.']]], 'brand_mode' => 'text', 'brand_label' => 'AC', 'published' => false, 'expected_revision' => 0], ...$extra];
    }

    public function test_existing_public_academy_identity_is_shown_without_creating_or_publishing_a_portfolio(): void
    {
        $this->tenant->forceFill(['avatar_path' => 'teachers/example.png'])->save();
        $this->login($this->owner);
        $this->get('/portfolio-test/portfolio/settings')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('portfolio.published', true)->where('portfolio.brand_mode', 'logo')
            ->where('imageUrl', '/portfolio-test/settings/avatar')->where('imageInherited', true)
            ->where('publicUrl', '/portfolio-test'));
        $this->assertSame(0, Portfolio::where('user_id', $this->owner->id)->count());
        $this->assertSame('/assets/teachers/portfolio-test/avatar', app(WorkspaceBrand::class)->data($this->tenant->fresh())['imageUrl']);
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['published' => true, 'brand_mode' => 'logo']))->assertOk();
        $row = Portfolio::where('user_id', $this->owner->id)->firstOrFail();
        $this->assertNull($row->image_path);
        $this->assertSame('/assets/teachers/portfolio-test/avatar', app(PublicPortfolio::class)->data($row)['imageUrl']);
        $this->assertSame('/assets/teachers/portfolio-test/avatar', app(WorkspaceBrand::class)->data($this->tenant->fresh())['imageUrl']);
        $this->tenant->forceFill(['published_at' => null])->save();
        $this->assertNull(app(WorkspaceBrand::class)->data($this->tenant->fresh())['imageUrl']);
    }

    public function test_string_hydrated_portfolio_owner_ids_keep_strict_ownership(): void
    {
        $this->login($this->owner);
        $this->postJson('/portfolio-test/portfolio/settings', $this->data())->assertOk();
        $row = Portfolio::where('user_id', $this->owner->id)->firstOrFail();
        $row->setRawAttributes([...$row->getAttributes(), 'user_id' => (string) $this->owner->id, 'tenant_id' => (string) $this->tenant->id]);
        $policy = new PortfolioPolicy;
        $this->assertTrue($policy->update($this->owner, $row));
        $this->assertFalse($policy->update($this->students[0], $row));
        $other = User::forTenant(Tenant::whereSlug('sample-beta')->firstOrFail())->where('role', 'owner')->firstOrFail();
        $this->assertFalse($policy->update($other, $row));
    }

    public function test_workspace_branding_uses_only_its_own_published_owner_identity(): void
    {
        $branding = app(WorkspaceBrand::class);
        $this->assertSame('/portfolio-test', $branding->data($this->tenant)['href']);
        $this->login($this->owner);
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['handle' => 'workspace-brand', 'brand_label' => 'WB', 'published' => true]))->assertOk();
        $this->login($this->students[0]);
        $this->get('/portfolio-test/person-1')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('workspaceBrand.href', '/workspace-brand')->where('workspaceBrand.label', 'WB')
            ->where('workspaceBrand.name.en', $this->tenant->name_en)->where('workspaceBrand.imageUrl', null)
            ->missing('workspaceBrand.mobile')->missing('workspaceBrand.image_path')->missing('workspaceBrand.bio_en'));
        $other = Tenant::factory()->create();
        $this->assertSame('/'.$other->slug, $branding->data($other)['href']);
        $row = Portfolio::where('tenant_id', $this->tenant->id)->where('user_id', $this->owner->id)->firstOrFail();
        $row->forceFill(['published' => false, 'brand_label' => 'PRIVATE'])->save();
        $this->assertSame('', $branding->data($this->tenant)['label']);
        $this->assertNull($branding->data($this->tenant)['imageUrl']);
        $this->assertSame('/portfolio-test', $branding->data($this->tenant)['href']);
    }

    public function test_interests_are_bounded_self_authored_and_visible_only_after_opt_in(): void
    {
        $interests = [['category' => 'sport', 'name' => ['ar' => 'كرة القدم', 'en' => null]], ['category' => 'game', 'name' => ['ar' => 'الشطرنج', 'en' => 'Chess']]];
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['interests' => $interests]))->assertOk();
        $row = Portfolio::forTenant($this->tenant)->where('user_id', $this->students[0]->id)->firstOrFail();
        $this->assertSame('كرة القدم', $row->interests[0]['name']['en']);
        $this->get('/p/fictional-creator')->assertNotFound();
        // A legacy client omitting this extension cannot silently erase authored interests.
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['expected_revision' => 1, 'published' => true]))->assertOk();
        auth('web')->logout();
        $this->get('/p/fictional-creator')->assertOk()->assertInertia(fn (Assert $p) => $p->where('portfolio.interests.1.name.en', 'Chess')->missing('portfolio.mobile')->missing('portfolio.grades'));
        $this->login($this->students[1]);
        // Another student's never-saved editor starts with neutral suggestions, never someone else's interests.
        $this->get('/portfolio-test/portfolio/settings')->assertInertia(fn (Assert $p) => $p->where('portfolio.interests', fn ($rows) => collect($rows)->pluck('name.ar')->doesntContain('الشطرنج'))->where('portfolio.revision', 0));
    }

    public function test_interests_reject_unknown_categories_private_keys_and_excessive_content(): void
    {
        foreach ([['category' => 'rank', 'name' => ['ar' => 'نص']], ['category' => 'hobby', 'name' => ['ar' => 'نص'], 'student_id' => $this->students[1]->id], ['category' => 'game', 'name' => ['ar' => str_repeat('x', 81)]]] as $interest) {
            $this->postJson('/portfolio-test/portfolio/settings', $this->data(['interests' => [$interest]]))->assertUnprocessable();
        }
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['interests' => array_fill(0, 13, ['category' => 'talent', 'name' => ['ar' => 'رسم']])]))->assertUnprocessable();
        $this->assertFalse(Portfolio::forTenant($this->tenant)->exists());
    }

    public function test_students_opt_in_and_public_responses_never_include_private_identity_or_academic_data(): void
    {
        $this->get('/portfolio-test/portfolio/settings')->assertOk()->assertInertia(fn (Assert $p) => $p->where('portfolio.published', false));
        $this->postJson('/portfolio-test/portfolio/settings', $this->data())->assertOk();
        $this->get('/p/fictional-creator')->assertNotFound();
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['published' => true, 'expected_revision' => 1]))->assertOk();
        auth('web')->logout();
        $this->get('/p/fictional-creator')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertInertia(fn (Assert $p) => $p->where('portfolio.name.en', 'Chosen public name')->where('portfolio.path', '/fictional-creator')->missing('portfolio.mobile')->missing('portfolio.user_id')->missing('portfolio.student_profile_id')->missing('portfolio.grades')->missing('portfolio.attendance')->missing('portfolio.guardian_mobile')->missing('portfolio.image_path'));
    }

    public function test_handles_are_global_permanently_reserved_and_independent_of_login_usernames(): void
    {
        $username = $this->students[0]->username;
        $version = $this->students[0]->fresh()->auth_version;
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['published' => true]))->assertOk();
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['handle' => 'new-creator', 'published' => true, 'expected_revision' => 1]))->assertOk();
        $this->get('/p/fictional-creator')->assertRedirect('/p/new-creator');
        $this->assertSame($username, $this->students[0]->fresh()->username);
        $this->assertSame($version, $this->students[0]->fresh()->auth_version);
        $this->login($this->students[1]);
        $this->postJson('/portfolio-test/portfolio/settings', $this->data())->assertUnprocessable()->assertJsonValidationErrors('handle');
        $other = Tenant::factory()->create(['slug' => 'portfolio-other']);
        $otherOwner = User::factory()->forTenant($other)->owner()->create();
        $this->login($otherOwner);
        $this->postJson('/portfolio-other/portfolio/settings', $this->data(['handle' => 'new-creator']))->assertUnprocessable();
    }

    public function test_ownership_cross_tenant_and_identity_injection_are_rejected(): void
    {
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['user_id' => $this->students[1]->id]))->assertUnprocessable();
        $this->postJson('/portfolio-test/portfolio/settings', $this->data())->assertOk();
        $this->login($this->students[1]);
        $this->get('/portfolio-test/portfolio/settings')->assertInertia(fn (Assert $p) => $p->where('portfolio.revision', 0));
        $other = Tenant::factory()->create(['slug' => 'portfolio-other']);
        $otherOwner = User::factory()->forTenant($other)->owner()->create();
        $this->login($otherOwner);
        $this->get('/portfolio-test/portfolio/settings')->assertNotFound();
        $this->postJson('/portfolio-test/portfolio/settings', $this->data())->assertNotFound();
    }

    public function test_unpublish_suspension_and_archiving_disable_public_pages_and_photos(): void
    {
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['published' => true]))->assertOk();
        $this->students[0]->forceFill(['status' => 'suspended'])->save();
        $this->get('/p/fictional-creator')->assertNotFound();
        $this->students[0]->forceFill(['status' => 'active'])->save();
        $this->tenant->forceFill(['status' => 'suspended'])->save();
        $this->get('/p/fictional-creator')->assertNotFound();
        $this->tenant->forceFill(['status' => 'active'])->save();
        $this->login($this->students[0]);
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['published' => false, 'expected_revision' => 1]))->assertOk();
        $this->get('/p/fictional-creator')->assertNotFound();
        $this->get('/p/fictional-creator/image')->assertNotFound();
    }

    public function test_public_image_is_explicitly_uploaded_and_revoked_with_publication(): void
    {
        Storage::fake('local');
        $image = UploadedFile::fake()->createWithContent('public.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a3WQAAAAASUVORK5CYII='));
        $this->post('/portfolio-test/portfolio/settings', [...$this->data(), 'skills' => json_encode($this->data()['skills']), 'services' => json_encode($this->data()['services']), 'image' => $image, 'brand_mode' => 'photo'], ['Accept' => 'application/json'])->assertOk();
        $row = Portfolio::forTenant($this->tenant)->firstOrFail();
        Storage::disk('local')->assertExists($row->image_path);
        $this->get('/p/fictional-creator/image')->assertNotFound();
        $this->get('/portfolio-test/portfolio/image')->assertOk();
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['published' => true, 'brand_mode' => 'photo', 'expected_revision' => 1]))->assertOk();
        $this->get('/p/fictional-creator/image')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['published' => true, 'brand_mode' => 'text', 'expected_revision' => 2]))->assertOk();
        $this->get('/p/fictional-creator/image')->assertNotFound();
        $this->get('/p/fictional-creator')->assertInertia(fn (Assert $p) => $p->where('portfolio.imageUrl', null));
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['published' => false, 'expected_revision' => 3, 'remove_image' => true]))->assertOk();
        Storage::disk('local')->assertMissing($row->image_path);
    }

    public function test_validation_stale_edits_escaped_content_and_guest_management_are_safe(): void
    {
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['handle' => '../invalid']))->assertUnprocessable();
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['skills' => array_fill(0, 13, ['ar' => 'أ', 'en' => 'A'])]))->assertUnprocessable();
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['published' => true, 'bio_en' => '<script>alert(1)</script>']))->assertOk();
        $this->postJson('/portfolio-test/portfolio/settings', $this->data())->assertConflict();
        $this->get('/p/fictional-creator')->assertOk()->assertDontSee('<script>alert(1)</script>', false);
        auth('web')->logout();
        $this->get('/portfolio-test/portfolio/settings')->assertRedirect('/portfolio-test/login');
    }

    public function test_teacher_home_uses_public_portfolio_without_exposing_account_contacts(): void
    {
        $this->login($this->owner);
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['published' => true]))->assertOk();
        auth('web')->logout();
        $this->get('/portfolio-test')->assertOk()->assertInertia(fn (Assert $p) => $p->where('portfolio.kind', 'teacher')->where('portfolio.name.en', 'Chosen public name')->missing('portfolio.mobile'));
    }

    public function test_short_username_routes_share_publication_privacy_and_permanent_aliases(): void
    {
        $this->postJson('/portfolio-test/portfolio/settings', $this->data())->assertOk();
        $this->get('/@fictional-creator')->assertNotFound();
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['published' => true, 'expected_revision' => 1]))->assertOk();
        auth('web')->logout();
        $this->get('/@fictional-creator')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertInertia(fn (Assert $p) => $p->where('portfolio.path', '/fictional-creator')->missing('portfolio.mobile')->missing('portfolio.grades'));
        $this->login($this->students[0]);
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['handle' => 'short-new-name', 'published' => true, 'expected_revision' => 2]))->assertOk();
        $this->get('/@fictional-creator')->assertRedirect('/@short-new-name');
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['handle' => 'short-new-name', 'published' => false, 'expected_revision' => 3]))->assertOk();
        $this->get('/@fictional-creator')->assertNotFound();
        $this->get('/@short-new-name')->assertNotFound();
    }

    public function test_bare_username_paths_publish_hide_redirect_and_reserve_system_and_workspace_names(): void
    {
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['handle' => 'admin']))->assertUnprocessable();
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['handle' => 'sample-beta']))->assertUnprocessable();
        $this->postJson('/portfolio-test/portfolio/settings', $this->data())->assertOk();
        $this->get('/fictional-creator')->assertNotFound();
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['published' => true, 'expected_revision' => 1]))->assertOk();
        auth('web')->logout();
        $this->get('/fictional-creator')->assertOk()->assertInertia(fn (Assert $p) => $p->where('portfolio.path', '/fictional-creator')->missing('portfolio.mobile')->missing('portfolio.grades'));
        $this->get('/@fictional-creator')->assertOk();
        $this->login($this->students[0]);
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['handle' => 'renamed-person', 'published' => true, 'expected_revision' => 2]))->assertOk();
        $this->get('/fictional-creator')->assertRedirect('/renamed-person');
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['handle' => 'renamed-person', 'published' => false, 'expected_revision' => 3]))->assertOk();
        $this->get('/fictional-creator')->assertNotFound();
        $this->get('/renamed-person')->assertNotFound();
    }

    public function test_composite_keys_reject_cross_tenant_portfolio_handles(): void
    {
        $this->postJson('/portfolio-test/portfolio/settings', $this->data())->assertOk();
        $row = Portfolio::forTenant($this->tenant)->firstOrFail();
        $other = Tenant::whereSlug('sample-beta')->firstOrFail();
        try {
            DB::table('portfolio_handles')->insert(['tenant_id' => $other->id, 'portfolio_id' => $row->id, 'handle' => 'invalid-parent']);
            $this->fail('Cross-tenant handle accepted.');
        } catch (QueryException $e) {
            $this->assertSame('23000', $e->errorInfo[0]);
        }
    }

    public function test_owner_team_cards_are_public_only_with_portfolio_and_never_create_accounts(): void
    {
        Storage::fake('local');
        $this->login($this->owner);
        $accounts = User::count();
        $member = ['id' => (string) Str::uuid(), 'name' => 'Fictional Team Member', 'role' => 'Learning support'];
        $image = UploadedFile::fake()->createWithContent('member.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aV1cAAAAASUVORK5CYII='));
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['published' => true, 'team' => [$member], 'team_images' => [$image]]))->assertOk();
        $row = Portfolio::forTenant($this->tenant)->where('user_id', $this->owner->id)->firstOrFail();
        $this->assertSame($accounts, User::count());
        $this->assertCount(1, $row->team);
        $this->assertStringStartsWith('portfolio/'.$this->tenant->id.'/team/', $row->team[0]['image_path']);
        $this->get('/p/fictional-creator')->assertOk()->assertInertia(fn (Assert $p) => $p->where('portfolio.team.0.name', $member['name'])->missing('portfolio.team.0.image_path')->missing('portfolio.team.0.id'));
        $this->get('/p/fictional-creator/team/0/image')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['published' => false, 'expected_revision' => 1]))->assertOk();
        $this->assertCount(1, $row->fresh()->team);
        $this->get('/p/fictional-creator/team/0/image')->assertNotFound();
        $this->get('/portfolio-test/portfolio/team/0/image')->assertOk();
    }

    public function test_students_cannot_add_team_and_forged_paths_are_rejected(): void
    {
        $member = ['id' => (string) Str::uuid(), 'name' => 'Fictional Member', 'role' => 'Mentor'];
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['team' => [$member]]))->assertUnprocessable();
        $this->login($this->owner);
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['team' => [[...$member, 'image_path' => 'private/photo.png']]]))->assertUnprocessable();
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['team' => [$member]]))->assertOk();
        $this->login($this->students[0]);
        $this->get('/portfolio-test/portfolio/team/0/image')->assertNotFound();
    }

    public function test_team_removal_cleans_photos_and_stale_edits_do_not_replace_cards(): void
    {
        Storage::fake('local');
        $this->login($this->owner);
        $member = ['id' => (string) Str::uuid(), 'name' => 'Fictional Member', 'role' => 'Mentor'];
        $image = UploadedFile::fake()->createWithContent('member.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aV1cAAAAASUVORK5CYII='));
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['team' => [$member], 'team_images' => [$image]]))->assertOk();
        $path = Portfolio::forTenant($this->tenant)->where('user_id', $this->owner->id)->firstOrFail()->team[0]['image_path'];
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['team' => [], 'expected_revision' => 0]))->assertConflict();
        Storage::disk('local')->assertExists($path);
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['team' => [], 'expected_revision' => 1]))->assertOk();
        Storage::disk('local')->assertMissing($path);
    }

    public function test_unified_owner_editor_saves_public_contact_and_identity_atomically(): void
    {
        $this->login($this->owner);
        $this->get('/portfolio-test/settings')->assertRedirect('/portfolio-test/portfolio/settings');
        $settings = PortfolioWorkspaceSettings::data($this->tenant->fresh());
        $settings['public_contact_email'] = 'public@example.test';
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['workspace_settings' => $settings, 'published' => true]))->assertOk();
        $tenant = $this->tenant->fresh();
        $this->assertSame('public@example.test', $tenant->public_contact_email);
        $this->assertSame('Chosen public name', $tenant->name_en);
        $this->assertSame('About text explicitly chosen for publication.', $tenant->introduction_en);
        $this->get('/portfolio-test/portfolio/settings')->assertInertia(fn (Assert $p) => $p->where('workspaceSettings.public_contact_email', 'public@example.test')->missing('workspaceSettings.owner')->missing('workspaceSettings.status'));
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['workspace_settings' => $settings, 'expected_revision' => 1]))->assertConflict();
        $this->assertSame(1, Portfolio::forTenant($this->tenant)->where('user_id', $this->owner->id)->value('revision'));
    }

    public function test_unified_settings_reject_students_and_unknown_identity_fields(): void
    {
        $settings = PortfolioWorkspaceSettings::data($this->tenant->fresh());
        $this->get('/portfolio-test/portfolio/settings')->assertInertia(fn (Assert $p) => $p->where('workspaceSettings', null));
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['workspace_settings' => $settings]))->assertUnprocessable();
        $this->login($this->owner);
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['workspace_settings' => [...$settings, 'tenant_id' => 999]]))->assertUnprocessable();
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['workspace_settings' => []]))->assertUnprocessable();
        $this->assertSame(0, Portfolio::forTenant($this->tenant)->count());
    }

    public function test_admin_public_setting_changes_cannot_be_overwritten_by_stale_portfolio_save(): void
    {
        $this->login($this->owner);
        $settings = PortfolioWorkspaceSettings::data($this->tenant->fresh());
        $this->tenant->forceFill(['public_contact_email' => 'newer@example.test'])->save();
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['workspace_settings' => $settings]))->assertConflict();
        $this->assertSame('newer@example.test', $this->tenant->fresh()->public_contact_email);
        $this->assertSame(0, Portfolio::forTenant($this->tenant)->count());
    }

    public function test_unified_draft_save_hides_public_page_without_copying_unpublished_bio(): void
    {
        $this->login($this->owner);
        $before = $this->tenant->fresh()->bio_en;
        $settings = PortfolioWorkspaceSettings::data($this->tenant->fresh());
        $settings['public_enabled'] = false;
        $this->postJson('/portfolio-test/portfolio/settings', $this->data(['workspace_settings' => $settings]))->assertOk();
        $this->assertNull($this->tenant->fresh()->published_at);
        $this->assertSame($before, $this->tenant->fresh()->bio_en);
        $this->get('/portfolio-test')->assertNotFound();
        $this->get('/p/fictional-creator')->assertNotFound();
        $this->get('/portfolio-test/portfolio/settings')->assertOk();
    }
}
