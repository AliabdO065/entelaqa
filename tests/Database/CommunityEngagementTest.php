<?php

namespace Tests\Database;

use App\Models\CommunityChallengeSubmission;
use App\Models\CommunityPollVote;
use App\Models\CommunityPost;
use App\Models\PlatformAdmin;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CommunityEngagementTest extends TestCase
{
    private Tenant $tenant;

    private User $owner;

    private array $students;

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
        $this->tenant = Tenant::factory()->create(['slug' => 'engagement-test']);
        $this->owner = User::factory()->forTenant($this->tenant)->owner()->create();
        foreach ([1, 2] as $n) {
            $user = User::factory()->forTenant($this->tenant)->create();
            $this->students[] = StudentProfile::factory()->forTenant($this->tenant)->create(['user_id' => $user->id, 'slug' => 'learner-'.$n]);
        }
        $this->login($this->owner);
    }

    private function login(User $user): void
    {
        $user->forceFill(['must_change_password' => false])->save();
        $this->actingAs($user, 'web')->withSession(['identity.web.version' => $user->auth_version]);
    }

    private function data(string $kind = 'poll'): array
    {
        return ['kind' => $kind, 'status' => 'published', 'title_ar' => 'نشاط تجريبي', 'title_en' => 'Fictional engagement', 'body_ar' => 'تفاصيل النشاط', 'body_en' => 'Fictional details',
            'closes_at' => now()->addDays(2)->toIso8601ZuluString(), 'poll_options' => [['label_ar' => 'أ', 'label_en' => 'A'], ['label_ar' => 'ب', 'label_en' => 'B']], 'expected_revision' => 0];
    }

    private function createPost(string $kind = 'poll'): CommunityPost
    {
        $this->postJson('/engagement-test/community', $this->data($kind))->assertOk();

        return CommunityPost::forTenant($this->tenant)->latest('id')->firstOrFail();
    }

    public function test_arabic_only_posts_fall_back_without_requiring_english(): void
    {
        foreach (['announcement', 'activity', 'poll', 'challenge'] as $kind) {
            $data = $this->data($kind);
            unset($data['title_en'],$data['body_en']);
            $data['poll_options'] = [['label_ar' => 'نعم', 'label_en' => ''], ['label_ar' => 'لا']];
            if ($kind === 'activity') {
                $data['starts_at'] = now()->addDay()->toIso8601ZuluString();
            }
            $this->postJson('/engagement-test/community', $data)->assertOk();
            $post = CommunityPost::forTenant($this->tenant)->latest('id')->firstOrFail();
            $this->assertSame($data['title_ar'], $post->title_en);
            $this->assertSame($data['body_ar'], $post->body_en);
            if ($kind === 'poll') {
                $this->assertSame(['نعم', 'لا'], $post->pollOptions()->orderBy('position')->pluck('label_en')->all());
            }
        }
    }

    public function test_duplicate_options_show_translated_messages_without_internal_field_names(): void
    {
        $data = $this->data();
        $data['poll_options'] = [['label_ar' => 'نعم', 'label_en' => 'Same'], ['label_ar' => 'لا', 'label_en' => 'Same']];
        $this->withCredentials()->withUnencryptedCookie('athar_locale', 'ar')->postJson('/engagement-test/community', $data)->assertUnprocessable()->assertJsonFragment(['poll_options.0.label_en' => ['اختيارات الاستطلاع بالإنجليزية مكررة. اكتب ترجمة مختلفة لكل اختيار، أو اترك الإنجليزي فارغًا.']]);
        $this->withCredentials()->withUnencryptedCookie('athar_locale', 'en')->postJson('/engagement-test/community', $data)->assertUnprocessable()->assertJsonFragment(['poll_options.0.label_en' => ['English poll choices must be different. Enter distinct translations or leave English empty.']]);
        $data['poll_options'] = [['label_ar' => ' نعم ', 'label_en' => ''], ['label_ar' => 'نعم', 'label_en' => null]];
        $this->postJson('/engagement-test/community', $data)->assertUnprocessable()->assertJsonValidationErrors('poll_options.0.label_ar');
    }

    public function test_optional_english_keeps_supplied_translations_and_validates_types_and_limits(): void
    {
        $data = $this->data();
        $data['body_en'] = '';
        $this->postJson('/engagement-test/community', $data)->assertOk();
        $post = CommunityPost::forTenant($this->tenant)->latest('id')->firstOrFail();
        $this->assertSame($data['title_en'], $post->title_en);
        $this->assertSame($data['body_ar'], $post->body_en);
        $this->postJson('/engagement-test/community', [...$data, 'title_en' => ['bad']])->assertUnprocessable();
        $this->postJson('/engagement-test/community', [...$data, 'title_en' => str_repeat('x', 161)])->assertUnprocessable();
        $this->postJson('/engagement-test/community', [...$data, 'title_ar' => ''])->assertUnprocessable();
    }

    public function test_poll_results_are_hidden_until_own_vote_and_votes_are_revisioned(): void
    {
        $post = $this->createPost();
        $options = $post->pollOptions()->orderBy('position')->get();
        $this->login($this->students[0]->user);
        $this->get('/engagement-test/community')->assertInertia(fn (Assert $p) => $p->where('posts.data.0.poll.results_visible', false)->where('posts.data.0.poll.options.0.count', null));
        $url = "/engagement-test/community/$post->id/vote";
        $this->postJson($url, ['poll_option_id' => $options[0]->id, 'expected_revision' => 0])->assertOk();
        $this->postJson($url, ['poll_option_id' => $options[0]->id, 'expected_revision' => 0])->assertOk();
        $this->postJson($url, ['poll_option_id' => $options[1]->id, 'expected_revision' => 0])->assertStatus(409);
        $this->postJson($url, ['poll_option_id' => $options[1]->id, 'expected_revision' => 1])->assertOk();
        $this->get('/engagement-test/community')->assertInertia(fn (Assert $p) => $p->where('posts.data.0.poll.results_visible', true)->where('posts.data.0.poll.options.1.count', 1)->missing('posts.data.0.poll.voters'));
        $this->login($this->students[1]->user);
        $this->get('/engagement-test/community')->assertInertia(fn (Assert $p) => $p->where('posts.data.0.poll.vote', null)->where('posts.data.0.poll.options.1.count', null));
        $this->assertSame(1, CommunityPollVote::where('community_post_id', $post->id)->count());
    }

    public function test_wrong_option_cross_tenant_staff_voting_and_role_injection_are_rejected(): void
    {
        $post = $this->createPost();
        $other = $this->createPost();
        $option = $other->pollOptions()->firstOrFail();
        $url = "/engagement-test/community/$post->id/vote";
        $this->postJson($url, ['poll_option_id' => $option->id, 'expected_revision' => 0])->assertForbidden();
        $this->login($this->students[0]->user);
        $this->postJson($url, ['poll_option_id' => $option->id, 'expected_revision' => 0])->assertNotFound();
        $this->postJson($url, ['poll_option_id' => $post->pollOptions()->first()->id, 'expected_revision' => 0, 'tenant_id' => $this->tenant->id])->assertUnprocessable();
        $otherTenant = Tenant::factory()->create(['slug' => 'engagement-other']);
        $otherUser = User::factory()->forTenant($otherTenant)->owner()->create();
        $this->login($otherUser);
        $this->get('/engagement-test/community')->assertNotFound();
        $this->postJson($url, ['poll_option_id' => $option->id, 'expected_revision' => 0])->assertNotFound();
    }

    public function test_published_content_is_immutable_deadlines_are_enforced_and_history_survives_archive(): void
    {
        $post = $this->createPost();
        $this->postJson("/engagement-test/community/$post->id/update", [...$this->data(), 'expected_revision' => 1])->assertUnprocessable();
        $this->login($this->students[0]->user);
        $this->travel(3)->days();
        $this->postJson("/engagement-test/community/$post->id/vote", ['poll_option_id' => $post->pollOptions()->first()->id, 'expected_revision' => 0])->assertUnprocessable();
        $this->get('/engagement-test/community')->assertInertia(fn (Assert $p) => $p->where('posts.data.0.poll.results_visible', true));
        $this->travelBack();
        $this->postJson("/engagement-test/community/$post->id/vote", ['poll_option_id' => $post->pollOptions()->first()->id, 'expected_revision' => 0])->assertOk();
        $this->login($this->owner);
        $this->postJson("/engagement-test/community/$post->id/archive", ['expected_revision' => 1, 'confirmed' => true])->assertOk();
        $this->assertSame(1, $post->votes()->count());
        $this->login($this->students[0]->user);
        $this->get('/engagement-test/community')->assertInertia(fn (Assert $p) => $p->has('posts.data', 0));
    }

    public function test_challenge_final_answers_are_private_idempotent_and_privately_reviewed(): void
    {
        $post = $this->createPost('challenge');
        $this->login($this->students[0]->user);
        $url = "/engagement-test/community/$post->id/submit-challenge";
        $data = ['answer_text' => 'Private fictional answer', 'confirmed' => true, 'expected_revision' => 0];
        $this->postJson($url, [...$data, 'confirmed' => false])->assertUnprocessable();
        $this->postJson($url, $data)->assertOk();
        $this->postJson($url, $data)->assertOk();
        $this->postJson($url, [...$data, 'answer_text' => 'Changed'])->assertUnprocessable();
        $this->get('/engagement-test/community')->assertInertia(fn (Assert $p) => $p->where('posts.data.0.challenge.submission.status', 'submitted')->missing('posts.data.0.challenge.submission.answer_text'));
        $this->getJson("/engagement-test/community/$post->id/answer")->assertOk()->assertJsonPath('answer_text', $data['answer_text']);
        $this->getJson("/engagement-test/community/$post->id/submissions")->assertForbidden();
        $row = $post->submissions()->firstOrFail();
        $review = "/engagement-test/community/$post->id/submissions/$row->id/review";
        $this->postJson($review, ['status' => 'completed', 'expected_revision' => 1])->assertForbidden();
        $this->login($this->students[1]->user);
        $this->getJson("/engagement-test/community/$post->id/answer")->assertNotFound();
        $this->get('/engagement-test/community')->assertInertia(fn (Assert $p) => $p->where('posts.data.0.challenge.submission', null));
        $this->login($this->owner);
        $this->getJson("/engagement-test/community/$post->id/submissions")->assertOk()->assertJsonPath('submissions.data.0.answer_text', $data['answer_text']);
        $this->postJson($review, ['status' => 'completed', 'feedback' => 'Well reasoned', 'expected_revision' => 1])->assertOk();
        $this->postJson($review, ['status' => 'needs_work', 'expected_revision' => 1])->assertStatus(409);
        $this->login($this->students[0]->user);
        $this->get('/engagement-test/community')->assertInertia(fn (Assert $p) => $p->where('posts.data.0.challenge.submission.feedback', 'Well reasoned'));
        $this->assertSame(1, CommunityChallengeSubmission::where('community_post_id', $post->id)->count());
    }

    public function test_validation_rejects_duplicate_options_excessive_windows_and_late_answers(): void
    {
        $data = $this->data();
        $data['poll_options'][1] = $data['poll_options'][0];
        $this->postJson('/engagement-test/community', $data)->assertUnprocessable();
        $this->postJson('/engagement-test/community', [...$this->data('challenge'), 'closes_at' => now()->addDays(8)->toIso8601ZuluString()])->assertUnprocessable();
        $post = $this->createPost('challenge');
        $this->login($this->students[0]->user);
        $this->travel(3)->days();
        $this->postJson("/engagement-test/community/$post->id/submit-challenge", ['answer_text' => 'Late', 'confirmed' => true, 'expected_revision' => 0])->assertUnprocessable();
    }

    public function test_database_constraints_reject_foreign_students_and_wrong_parent_types(): void
    {
        $poll = $this->createPost();
        $challenge = $this->createPost('challenge');
        $foreign = Tenant::whereSlug('sample-beta')->firstOrFail()->studentProfiles()->firstOrFail();
        $cases = [
            ['community_poll_votes', ['tenant_id' => $this->tenant->id, 'community_post_id' => $poll->id, 'poll_option_id' => $poll->pollOptions()->first()->id, 'student_profile_id' => $foreign->id]],
            ['community_poll_options', ['tenant_id' => $this->tenant->id, 'community_post_id' => $challenge->id, 'position' => 1, 'label_ar' => 'أ', 'label_en' => 'A']],
            ['community_challenge_submissions', ['tenant_id' => $this->tenant->id, 'community_post_id' => $poll->id, 'student_profile_id' => $this->students[0]->id, 'answer_text' => 'Wrong type']],
        ];
        foreach ($cases as [$table,$data]) {
            try {
                DB::table($table)->insert($data);
                $this->fail('Composite relationship accepted an invalid identity/type.');
            } catch (QueryException $e) {
                $this->assertSame('23000', $e->errorInfo[0]);
            }
        }
    }

    public function test_admin_review_uses_its_own_guard_and_nested_post_binding(): void
    {
        $post = $this->createPost('challenge');
        $other = $this->createPost('challenge');
        $this->login($this->students[0]->user);
        $this->postJson("/engagement-test/community/$post->id/submit-challenge", ['answer_text' => 'Fictional private answer', 'confirmed' => true, 'expected_revision' => 0])->assertOk();
        $row = $post->submissions()->firstOrFail();
        auth('web')->logout();
        $this->getJson("/engagement-test/community/$post->id/answer")->assertRedirect('/engagement-test/login');
        $admin = PlatformAdmin::firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($admin, 'admin')->withSession(['identity.admin.version' => $admin->auth_version]);
        $base = '/admin/tenants/'.$this->tenant->id.'/community';
        $this->getJson("$base/$post->id/submissions")->assertOk()->assertJsonCount(1, 'submissions.data');
        $this->postJson("$base/$other->id/submissions/$row->id/review", ['status' => 'completed', 'expected_revision' => 1])->assertNotFound();
        $this->postJson("$base/$post->id/submissions/$row->id/review", ['status' => 'completed', 'expected_revision' => 1])->assertOk();
        $this->postJson("$base/$post->id/submit-challenge", ['answer_text' => 'Forbidden', 'confirmed' => true, 'expected_revision' => 0])->assertForbidden();
    }

    public function test_feed_query_count_stays_bounded_when_poll_count_grows(): void
    {
        $this->createPost();
        $this->login($this->students[0]->user);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->get('/engagement-test/community')->assertOk();
        $initial = count(DB::getQueryLog());
        $this->login($this->owner);
        foreach (range(1, 10) as $n) {
            $this->createPost();
        }
        $this->login($this->students[0]->user);
        DB::flushQueryLog();
        $this->get('/engagement-test/community')->assertOk();
        $expanded = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertLessThanOrEqual($initial + 2, $expanded, 'Poll options, counts and own state must be eager loaded.');
    }
}
