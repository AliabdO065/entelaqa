<?php

namespace Tests\Database;

use App\Models\CommunityPost;
use App\Models\PlatformAdmin;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CommunityTest extends TestCase
{
    private Tenant $tenant;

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
        $this->tenant = Tenant::factory()->create(['slug' => 'community-test']);
        $this->owner = User::factory()->forTenant($this->tenant)->owner()->create();
        foreach ([1, 2] as $number) {
            $user = User::factory()->forTenant($this->tenant)->create(['name_en' => 'Fictional Learner '.$number]);
            StudentProfile::factory()->forTenant($this->tenant)->create(['user_id' => $user->id, 'slug' => 'learner-'.$number]);
        }
        $this->asUser($this->owner);
    }

    private function asUser(User $user): void
    {
        $user->forceFill(['must_change_password' => false])->save();
        $this->actingAs($user, 'web')->withSession(['identity.web.version' => $user->auth_version]);
    }

    private function data(array $extra = []): array
    {
        return [...['kind' => 'activity', 'status' => 'published', 'title_ar' => 'حجز كورة تجريبي', 'title_en' => 'Fictional football booking',
            'body_ar' => 'دعوة تجريبية للمشاركة.', 'body_en' => 'A fictional invitation to join.', 'location_ar' => 'ملعب تجريبي', 'location_en' => 'Fictional pitch',
            'starts_at' => now()->addDay()->toIso8601ZuluString(), 'capacity' => 1, 'expected_revision' => 0], ...$extra];
    }

    private function publishedActivity(): CommunityPost
    {
        $this->postJson('/community-test/community', $this->data())->assertOk();

        return CommunityPost::forTenant($this->tenant)->latest('id')->firstOrFail();
    }

    public function test_published_feed_is_private_bounded_and_exposes_only_own_response_and_public_contact(): void
    {
        $post = $this->publishedActivity();
        CommunityPost::factory()->forTenant($this->tenant)->create(['created_by_user_id' => $this->owner->id]);
        $student = $this->tenant->studentProfiles()->whereSlug('learner-1')->firstOrFail();
        $this->asUser($student->user);
        $response = $this->get('/community-test/community')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->has('posts.data', 1)->where('posts.data.0.id', $post->id)->where('posts.data.0.response', null)
            ->missing('posts.data.0.created_by_user_id')->missing('posts.data.0.responses')->where('staff', false)->where('contact.mobile', null));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('Fictional Learner 2', $response->getContent());
        $this->getJson('/community-test/community/'.$post->id.'/participants')->assertForbidden();
        $this->postJson('/community-test/community', $this->data())->assertForbidden();
        $this->getJson('/community-test/community?status=draft')->assertUnprocessable();
    }

    public function test_capacity_retries_withdrawal_and_stale_revisions_preserve_one_response(): void
    {
        $post = $this->publishedActivity();
        $students = $this->tenant->studentProfiles()->orderBy('id')->take(2)->get();
        $url = '/community-test/community/'.$post->id.'/respond';
        $this->asUser($students[0]->user);
        $this->postJson($url, ['status' => 'going', 'expected_revision' => 0])->assertOk();
        $this->postJson($url, ['status' => 'going', 'expected_revision' => 0])->assertOk();
        $this->assertSame(1, $post->responses()->count());
        $this->assertSame(1, $post->responses()->firstOrFail()->revision);
        $this->asUser($students[1]->user);
        $this->postJson($url, ['status' => 'going', 'expected_revision' => 0])->assertUnprocessable();
        $this->postJson($url, ['status' => 'interested', 'expected_revision' => 0])->assertOk();
        $this->asUser($students[0]->user);
        $this->postJson($url, ['status' => 'declined', 'expected_revision' => 1])->assertOk();
        $this->asUser($students[1]->user);
        $this->postJson($url, ['status' => 'going', 'expected_revision' => 1])->assertOk();
        $this->postJson($url, ['status' => 'declined', 'expected_revision' => 0])->assertConflict();
        $this->assertSame(1, $post->responses()->reserved()->count());
        $this->assertSame(2, $post->responses()->count());
        $this->assertSame(4, DB::table('activity_logs')->where('subject_type', 'community_post')->where('subject_id', $post->id)->where('action', 'like', 'community.rsvp.%')->count());
    }

    public function test_cross_tenant_bindings_and_identity_injection_fail_without_writes(): void
    {
        $post = $this->publishedActivity();
        $other = Tenant::whereSlug('sample-beta')->firstOrFail();
        $foreign = CommunityPost::factory()->forTenant($other)->create(['created_by_user_id' => $other->owner->id]);
        $this->postJson('/community-test/community/'.$foreign->id.'/archive', ['confirmed' => true, 'expected_revision' => 1])->assertNotFound();
        $this->postJson('/community-test/community', $this->data(['tenant_id' => $other->id]))->assertUnprocessable();
        $this->asUser($this->tenant->studentProfiles()->firstOrFail()->user);
        $this->postJson('/community-test/community/'.$foreign->id.'/respond', ['status' => 'going', 'expected_revision' => 0])->assertNotFound();
        $this->postJson('/community-test/community/'.$post->id.'/respond', ['status' => 'going', 'expected_revision' => 0, 'student_profile_id' => $other->studentProfiles()->firstOrFail()->id])->assertUnprocessable();
        $this->assertSame(0, $post->responses()->count());
    }

    public function test_archive_deadline_and_invalid_changes_preserve_history(): void
    {
        $post = $this->publishedActivity();
        $this->asUser($this->tenant->studentProfiles()->firstOrFail()->user);
        $this->postJson('/community-test/community/'.$post->id.'/respond', ['status' => 'going', 'expected_revision' => 0])->assertOk();
        $this->getJson('/community-test/community/'.$post->id.'/respond')->assertMethodNotAllowed();
        $this->asUser($this->owner);
        $this->postJson('/community-test/community/'.$post->id.'/update', $this->data(['kind' => 'announcement', 'starts_at' => null, 'capacity' => null, 'expected_revision' => 1]))->assertUnprocessable();
        $this->postJson('/community-test/community/'.$post->id.'/archive', ['confirmed' => false, 'expected_revision' => 1])->assertUnprocessable();
        $this->postJson('/community-test/community/'.$post->id.'/archive', ['confirmed' => true, 'expected_revision' => 0])->assertConflict();
        $this->postJson('/community-test/community/'.$post->id.'/archive', ['confirmed' => true, 'expected_revision' => 1])->assertOk();
        $this->assertSame('archived', $post->fresh()->status);
        $this->assertSame(1, $post->responses()->count());
        $this->asUser($this->tenant->studentProfiles()->firstOrFail()->user);
        $this->get('/community-test/community')->assertInertia(fn (Assert $p) => $p->has('posts.data', 0));
        $this->postJson('/community-test/community/'.$post->id.'/respond', ['status' => 'declined', 'expected_revision' => 1])->assertForbidden();
    }

    public function test_account_status_changes_do_not_silently_free_confirmed_places(): void
    {
        $post = $this->publishedActivity();
        $students = $this->tenant->studentProfiles()->orderBy('id')->take(2)->get();
        $url = '/community-test/community/'.$post->id.'/respond';
        $this->asUser($students[0]->user);
        $this->postJson($url, ['status' => 'going', 'expected_revision' => 0])->assertOk();
        $students[0]->user->forceFill(['status' => 'suspended'])->save();
        $this->asUser($students[1]->user);
        $this->postJson($url, ['status' => 'going', 'expected_revision' => 0])->assertUnprocessable();
        $this->assertSame(1, $post->responses()->reserved()->count());
    }

    public function test_past_activities_and_announcements_cannot_accept_responses(): void
    {
        $post = $this->publishedActivity();
        $announcement = CommunityPost::factory()->forTenant($this->tenant)->create(['created_by_user_id' => $this->owner->id, 'status' => 'published', 'published_at' => now()]);
        $this->asUser($this->tenant->studentProfiles()->firstOrFail()->user);
        $this->postJson('/community-test/community/'.$announcement->id.'/respond', ['status' => 'going', 'expected_revision' => 0])->assertForbidden();
        $this->travel(2)->days();
        $this->postJson('/community-test/community/'.$post->id.'/respond', ['status' => 'going', 'expected_revision' => 0])->assertUnprocessable();
        $this->travelBack();
        $this->assertSame(0, $post->responses()->count());
    }

    public function test_admin_context_is_separate_and_guests_cannot_view_or_respond(): void
    {
        $post = $this->publishedActivity();
        auth('web')->logout();
        $this->get('/community-test/community')->assertRedirect('/community-test/login');
        $this->postJson('/community-test/community/'.$post->id.'/respond', ['status' => 'going', 'expected_revision' => 0])->assertRedirect('/community-test/login');
        $admin = PlatformAdmin::firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($admin, 'admin')->withSession(['identity.admin.version' => $admin->auth_version]);
        $this->get('/admin/tenants/'.$this->tenant->id.'/community')->assertOk()->assertInertia(fn (Assert $p) => $p->where('staff', true)->where('canManage', true));
        $this->postJson('/admin/tenants/'.$this->tenant->id.'/community/'.$post->id.'/respond', ['status' => 'going', 'expected_revision' => 0])->assertForbidden();
        $this->getJson('/admin/tenants/'.$this->tenant->id.'/community/'.$post->id.'/participants')->assertOk()->assertJsonCount(0, 'participants.data');
    }

    public function test_composite_foreign_key_rejects_a_student_from_another_workspace(): void
    {
        $post = $this->publishedActivity();
        $foreign = Tenant::whereSlug('sample-beta')->firstOrFail()->studentProfiles()->firstOrFail();
        try {
            DB::table('community_responses')->insert(['tenant_id' => $this->tenant->id, 'community_post_id' => $post->id, 'student_profile_id' => $foreign->id, 'status' => 'going', 'created_at' => now(), 'updated_at' => now()]);
            $this->fail('Cross-workspace response was accepted.');
        } catch (QueryException $exception) {
            $this->assertSame('23000', $exception->errorInfo[0]);
        }
        $this->assertSame(0, $post->responses()->count());
    }
}
