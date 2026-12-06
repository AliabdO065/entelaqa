<?php

namespace Tests\Database;

use App\Mail\InquiryReceived;
use App\Models\ContactLead;
use App\Models\PlatformAdmin;
use App\Models\PlatformContactLead;
use App\Models\SiteSetting;
use App\Models\Tenant;
use App\Support\InquiryTokens;
use Carbon\Carbon;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicContactTest extends TestCase
{
    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_MYSQL_SCHEMA_TESTS') !== '1') {
            $this->markTestSkipped('Requires owned disposable MySQL.');
        }
        $this->assertMatchesRegularExpression('/^othtas_schema_test_[a-z0-9_]+$/', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        $this->travelTo(Carbon::parse('2026-11-09 12:00:00', 'UTC'));
        $this->beforeApplicationDestroyed(fn () => $this->travelBack());
        $this->tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
        $this->tenant->forceFill(['published_at' => now()->subDay()])->save();
        config(['inquiries.notifications' => false]);
        Mail::fake();
    }

    private function payload(?Tenant $tenant = null): array
    {
        $token = app(InquiryTokens::class)->issue($tenant?->id);
        $this->travel(3)->seconds();

        return ['name' => 'Fictional Contact Visitor', 'mobile' => '01012345678', 'email' => 'visitor@example.test', 'type' => 'parent', 'message' => 'A fictional private question about lessons.', 'website' => '', 'form_token' => $token];
    }

    private function admin(): void
    {
        $a = PlatformAdmin::firstOrFail();
        $a->forceFill(['must_change_password' => false])->save();
        $this->actingAs($a, 'admin')->withSession(['identity.admin.version' => $a->auth_version]);
    }

    private function owner(?Tenant $t = null): void
    {
        $owner = ($t ?? $this->tenant)->owner;
        $owner->forceFill(['must_change_password' => false])->save();
        $this->actingAs($owner, 'web')->withSession(['identity.web.version' => $owner->auth_version]);
    }

    public function test_platform_and_tenant_forms_store_only_in_the_intended_inbox_and_normalize_phones(): void
    {
        $before = PlatformContactLead::count();
        $this->postJson('/contact', $this->payload())->assertCreated()->assertExactJson(['received' => true]);
        $this->assertSame($before + 1, PlatformContactLead::count());
        $this->assertSame('+201012345678', PlatformContactLead::latest('id')->firstOrFail()->mobile);
        $count = $this->tenant->contactLeads()->count();
        $this->postJson('/sample-alpha/contact', $this->payload($this->tenant))->assertCreated();
        $this->assertSame($count + 1, $this->tenant->contactLeads()->count());
        $this->assertSame($before + 1, PlatformContactLead::count());
        Mail::assertNothingSent();
    }

    public function test_validation_spoofing_and_anti_spam_leave_no_stored_messages(): void
    {
        $before = ContactLead::count();
        $data = $this->payload($this->tenant);
        $data['tenant_id'] = Tenant::whereSlug('sample-beta')->firstOrFail()->id;
        $this->postJson('/sample-alpha/contact', $data)->assertUnprocessable();
        unset($data['tenant_id']);
        $data['mobile'] = 'bad';
        $data['email'] = 'bad';
        $data['type'] = 'admin';
        $this->postJson('/sample-alpha/contact', $data)->assertUnprocessable()->assertJsonValidationErrors(['mobile', 'email', 'type']);
        $data = $this->payload($this->tenant);
        $data['website'] = 'bot.example';
        $this->postJson('/sample-alpha/contact', $data)->assertStatus(202);
        $this->assertSame($before, ContactLead::count());
        Mail::assertNothingSent();
    }

    public function test_tokens_are_bound_to_the_recipient_expire_and_require_a_minimum_fill_time(): void
    {
        $data = $this->payload($this->tenant);
        $this->postJson('/contact', $data)->assertUnprocessable();
        $data = $this->payload();
        $this->travel(121)->minutes();
        $this->postJson('/contact', $data)->assertUnprocessable();
        $data = $this->payload();
        $data['form_token'] = app(InquiryTokens::class)->issue(null);
        $this->postJson('/contact', $data)->assertUnprocessable();
    }

    public function test_rate_limits_are_shared_across_public_inquiry_targets(): void
    {
        $data = $this->payload();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/contact', $data)->assertCreated();
        }
        $this->postJson('/sample-alpha/contact', $this->payload($this->tenant))->assertTooManyRequests();
    }

    public function test_hidden_or_suspended_workspaces_and_alias_posts_cannot_receive_leads(): void
    {
        $data = $this->payload($this->tenant);
        $this->tenant->forceFill(['published_at' => null])->save();
        $this->postJson('/sample-alpha/contact', $data)->assertNotFound();
        $this->tenant->forceFill(['published_at' => now()->subDay(), 'status' => 'suspended'])->save();
        $this->postJson('/sample-alpha/contact', $data)->assertNotFound();
        $this->tenant->forceFill(['status' => 'active'])->save();
        $this->tenant->slugs()->create(['slug' => 'old-contact-alias']);
        $this->postJson('/old-contact-alias/contact', $data)->assertNotFound();
    }

    public function test_owner_inbox_and_note_updates_are_tenant_scoped_and_students_are_forbidden(): void
    {
        $lead = ContactLead::factory()->forTenant($this->tenant)->create();
        $foreign = ContactLead::factory()->forTenant(Tenant::whereSlug('sample-beta')->firstOrFail())->create(['name' => 'PRIVATE-FOREIGN-LEAD']);
        $this->owner();
        $this->get('/sample-alpha/contact')->assertOk()->assertDontSee('PRIVATE-FOREIGN-LEAD');
        $this->postJson('/sample-alpha/contact/'.$foreign->id, ['status' => 'closed', 'revision' => 1])->assertNotFound();
        $this->postJson('/sample-alpha/contact/'.$lead->id, ['status' => 'contacted', 'private_notes' => 'PRIVATE-STAFF-NOTE', 'revision' => 1])->assertOk();
        $this->assertSame('contacted', $lead->fresh()->status);
        $this->assertSame('PRIVATE-STAFF-NOTE', $lead->fresh()->private_notes);
        $this->assertNotSame('PRIVATE-STAFF-NOTE', DB::table('contact_leads')->where('id', $lead->id)->value('private_notes'));
        $this->postJson('/sample-alpha/contact/'.$lead->id, ['status' => 'closed', 'revision' => 1])->assertConflict();
        $student = $this->tenant->users()->where('role', 'student')->firstOrFail();
        $student->forceFill(['must_change_password' => false])->save();
        $this->actingAs($student, 'web')->withSession(['identity.web.version' => $student->auth_version]);
        $this->get('/sample-alpha/contact')->assertForbidden();
        $this->postJson('/sample-alpha/contact/'.$lead->id, ['status' => 'converted', 'revision' => 2])->assertForbidden();
        $this->get('/admin/contact')->assertRedirect('/admin/login');
    }

    public function test_admin_sees_platform_leads_separately_and_can_manage_an_explicit_tenant_inbox(): void
    {
        $global = PlatformContactLead::factory()->create(['name' => 'Platform-only inquiry']);
        $private = ContactLead::factory()->forTenant($this->tenant)->create(['name' => 'Tenant-only inquiry']);
        $this->admin();
        $this->get('/admin/contact')->assertOk()->assertSee('Platform-only inquiry')->assertDontSee('Tenant-only inquiry');
        $this->get('/admin/tenants/'.$this->tenant->id.'/contact')->assertOk()->assertSee('Tenant-only inquiry')->assertDontSee('Platform-only inquiry');
        $this->postJson('/admin/contact/'.$global->id, ['status' => 'closed', 'private_notes' => 'Private platform notes', 'revision' => 1])->assertOk();
        $this->assertNotNull($global->fresh()->closed_at);
        $this->postJson('/admin/contact/'.$global->id, ['status' => 'new', 'revision' => 2])->assertOk();
        $this->assertNull($global->fresh()->closed_at);
        $this->assertSame('Private platform notes', $global->fresh()->private_notes);
    }

    public function test_optional_mail_is_off_by_default_and_only_sends_a_private_inbox_link_when_smtp_is_enabled(): void
    {
        config(['inquiries.notifications' => true, 'inquiries.platform_recipient' => 'operator@example.test', 'mail.default' => 'log']);
        $this->postJson('/contact', $this->payload())->assertCreated();
        Mail::assertNothingSent();
        config(['mail.default' => 'smtp']);
        $this->postJson('/contact', $this->payload())->assertCreated();
        Mail::assertSent(InquiryReceived::class, fn ($mail) => $mail->hasTo('operator@example.test') && ! str_contains($mail->render(), 'fictional private question'));
    }

    private function settings(): array
    {
        return [...SiteSetting::findOrFail(1)->only(['name_ar', 'name_en', 'subtitle_ar', 'subtitle_en', 'bio_ar', 'bio_en', 'brand_color', 'default_appearance', 'revision']),
            'subjects' => [['ar' => 'فيزياء', 'en' => 'Physics']], 'public_contact_phone' => '01012345678', 'public_contact_email' => 'public@example.test', 'public_address_ar' => 'عنوان عام', 'public_address_en' => 'Public address'];
    }

    public function test_public_inquiries_require_real_csrf_protection(): void
    {
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $before = PlatformContactLead::count();
        $this->postJson('/contact', $this->payload())->assertStatus(419);
        $this->assertSame($before, PlatformContactLead::count());
        $this->withSession(['_token' => 'inquiry-csrf-token'])->postJson('/contact', [...$this->payload(), '_token' => 'inquiry-csrf-token'])->assertCreated();
    }

    public function test_only_admin_edits_site_fields_and_public_props_never_include_private_paths_or_notes(): void
    {
        $this->owner();
        $this->postJson('/admin/settings', $this->settings())->assertRedirect('/admin/login');
        $this->admin();
        $data = $this->settings();
        $data['name_en'] = 'Custom public platform';
        $data['brand_color'] = 'emerald';
        $this->postJson('/admin/settings', $data)->assertOk();
        $this->postJson('/admin/settings', $data)->assertConflict();
        $this->get('/')->assertOk()->assertInertia(fn (Assert $p) => $p->where('site.name.en', 'Custom public platform')->where('site.brandColor', 'emerald')->missing('site.photo_path')->missing('site.private_notes')->missing('site.revision'));
        $this->assertSame('Fictional Platform', SiteSetting::factory()->make()->name_en);
    }

    public function test_site_photo_uploads_are_validated_and_controlled_without_public_storage_paths(): void
    {
        Storage::fake('local');
        $this->admin();
        $this->post('/admin/settings', [...$this->settings(), 'photo' => UploadedFile::fake()->create('attack.svg', 1, 'image/svg+xml')], ['Accept' => 'application/json'])->assertUnprocessable();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aV1cAAAAASUVORK5CYII=');
        $this->post('/admin/settings', [...$this->settings(), 'photo' => UploadedFile::fake()->createWithContent('photo.png', $png)], ['Accept' => 'application/json'])->assertOk();
        $path = SiteSetting::findOrFail(1)->photo_path;
        Storage::disk('local')->assertExists($path);
        $this->get('/assets/platform/photo')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/')->assertDontSee($path)->assertInertia(fn (Assert $p) => $p->where('site.photoUrl', fn ($url) => str_starts_with($url, '/assets/platform/photo')));
    }

    public function test_owner_public_branding_is_independent_of_private_contacts_and_other_workspaces(): void
    {
        $this->owner();
        $other = Tenant::whereSlug('sample-beta')->firstOrFail();
        $privateEmail = $this->tenant->owner->email;
        $data = ['name_ar' => 'مساحة تعليمية', 'name_en' => 'Public learning workspace', 'published' => true,
            'specializations' => [['ar' => 'علوم', 'en' => 'Science']], 'public_grade_levels' => [],
            'public_contact_email' => 'public-teacher@example.test', 'public_address_ar' => 'عنوان عام', 'public_address_en' => 'Public address',
            'brand_color' => 'emerald', 'default_appearance' => 'dark'];
        $this->patchJson('/sample-alpha/settings', $data)->assertOk();
        $this->assertSame($privateEmail, $this->tenant->owner->fresh()->email);
        $this->assertNotSame('public-teacher@example.test', $other->fresh()->public_contact_email);
        $this->get('/sample-alpha')->assertInertia(fn (Assert $p) => $p->where('teacher.contactEmail', 'public-teacher@example.test')
            ->where('teacher.brandColor', 'emerald')->where('teacher.defaultAppearance', 'dark')->where('teacher.subjects.0.en', 'Science')->missing('teacher.owner')->missing('teacher.email'));
        $this->patchJson('/sample-beta/settings', $data)->assertNotFound();
        $this->patchJson('/sample-alpha/settings', [...$data, 'brand_color' => 'url(javascript:alert(1))'])->assertUnprocessable();
    }

    public function test_public_seo_is_escaped_canonical_and_student_pages_keep_noindex(): void
    {
        SiteSetting::findOrFail(1)->update(['name_en' => '<script>alert(1)</script>', 'bio_en' => 'A public description.']);
        $this->withUnencryptedCookies(['athar_locale' => 'en'])->get('/?tracking=unsafe')->assertOk()->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertDontSee('<script>alert(1)</script>', false)->assertSee('rel="canonical"', false);
        $this->owner();
        $this->get('/sample-alpha/learner-1')->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee('content="noindex,nofollow"', false);
    }
}
