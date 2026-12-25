<?php

namespace Tests\Database;

use App\Models\PlatformAdmin;
use App\Models\StudentProfile;
use App\Models\StudyCard;
use App\Models\StudyDay;
use App\Models\StudyItem;
use App\Models\StudyNote;
use App\Models\StudySession;
use App\Models\Tenant;
use App\Models\User;
use App\Support\StudyTools;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class StudyToolsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_MYSQL_SCHEMA_TESTS') !== '1') {
            $this->markTestSkipped('Owned disposable MySQL required.');
        }
        $this->assertMatchesRegularExpression('/^othtas_schema_test_[a-z0-9_]+$/', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        config(['hashing.bcrypt.rounds' => 4]);
    }

    private function signIn(User $user): void
    {
        $user->forceFill(['must_change_password' => false])->save();
        $this->actingAs($user->fresh(), 'web')->withSession(['identity.web.version' => $user->fresh()->auth_version]);
    }

    private function students(Tenant $tenant): array
    {
        $rows = StudentProfile::forTenant($tenant)->with('user')->whereHas('user', fn ($q) => $q->where('status', 'active'))->orderBy('id')->limit(2)->get();
        $this->assertCount(2, $rows);

        return [$rows[0]->user, $rows[1]->user];
    }

    public function test_only_platform_admin_enables_tools_and_disabled_tools_fail_closed(): void
    {
        $tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
        $owner = $tenant->owner;
        [$student] = $this->students($tenant);
        $this->signIn($student);
        $this->get('/sample-alpha/study')->assertForbidden();
        $this->postJson('/sample-alpha/study/item-save', ['kind' => 'goal', 'title' => 'x'])->assertForbidden();

        $this->signIn($owner);
        $this->patchJson('/sample-alpha/settings', ['name_ar' => $tenant->name_ar, 'published' => false, 'specializations' => [], 'public_grade_levels' => [], 'study_tools' => ['planner']])->assertUnprocessable();
        $admin = PlatformAdmin::firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($admin, 'admin')->withSession(['identity.admin.version' => $admin->auth_version]);
        $payload = ['name_ar' => $tenant->name_ar, 'owner_name_ar' => $owner->name_ar, 'mobile' => $owner->mobile, 'slug' => $tenant->slug, 'status' => 'active', 'owner_status' => 'active', 'published' => false, 'specializations' => [], 'public_grade_levels' => []];
        $this->patchJson('/admin/tenants/'.$tenant->id, [...$payload, 'study_tools' => ['planner', 'hacking']])->assertUnprocessable();
        $this->patchJson('/admin/tenants/'.$tenant->id, [...$payload, 'study_tools' => json_encode(['planner', 'cards'])])->assertOk();
        $this->assertSame(['planner', 'cards'], StudyTools::enabled($tenant->fresh()));

        $this->signIn($student);
        $this->get('/sample-alpha/study')->assertOk()->assertInertia(fn ($page) => $page->component('StudySpace')->where('tools', ['planner', 'cards'])
            ->where('workspaceFeatures.study', ['planner', 'cards']));
        $this->get('/sample-alpha/study/focus')->assertNotFound();
        $this->postJson('/sample-alpha/study/session-log', ['client_key' => (string) Str::uuid(), 'minutes' => 25])->assertForbidden();
        $this->postJson('/sample-alpha/study/item-save', ['kind' => 'goal', 'title' => 'Read chapter 1'])->assertRedirect();

        // Staff never open a student's private study space.
        $this->signIn($owner->fresh());
        $this->get('/sample-alpha/study')->assertForbidden();
        $this->postJson('/sample-alpha/study/item-save', ['kind' => 'goal', 'title' => 'x'])->assertForbidden();

        // Turning the tools off hides them again without deleting the student's data.
        $this->actingAs($admin, 'admin')->withSession(['identity.admin.version' => $admin->auth_version]);
        $this->patchJson('/admin/tenants/'.$tenant->id, [...$payload, 'study_tools' => '[]'])->assertOk();
        $this->assertNull($tenant->fresh()->study_tools);
        $this->assertSame(1, StudyItem::forTenant($tenant)->count());
        $this->signIn($student);
        $this->get('/sample-alpha/study')->assertForbidden();
    }

    public function test_study_data_is_private_to_its_own_student_and_tenant(): void
    {
        $tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
        $tenant->forceFill(['study_tools' => StudyTools::TOOLS])->save();
        $beta = Tenant::whereSlug('sample-beta')->firstOrFail();
        $beta->forceFill(['study_tools' => StudyTools::TOOLS])->save();
        [$first, $second] = $this->students($tenant);
        $this->signIn($first);
        $this->post('/sample-alpha/study/item-save', ['kind' => 'exam', 'title' => 'Grammar exam', 'due_on' => StudyTools::today($tenant)->addDays(3)->toDateString()])->assertRedirect();
        $this->post('/sample-alpha/study/note-save', ['title' => 'Summary', 'body' => 'Private words'])->assertRedirect();
        $item = StudyItem::forTenant($tenant)->firstOrFail();
        $note = StudyNote::forTenant($tenant)->firstOrFail();
        $this->get('/sample-alpha/study')->assertOk()->assertInertia(fn ($page) => $page->where('nextExam.title', 'Grammar exam')->where('nextExam.days', 3));

        $this->signIn($second);
        $this->get('/sample-alpha/study/planner')->assertOk()->assertInertia(fn ($page) => $page->where('items', []));
        $this->get('/sample-alpha/study/notes?note='.$note->id)->assertNotFound();
        $this->post('/sample-alpha/study/item-toggle', ['id' => $item->id])->assertNotFound();
        $this->post('/sample-alpha/study/item-delete', ['id' => $item->id])->assertNotFound();
        $this->post('/sample-alpha/study/note-save', ['id' => $note->id, 'revision' => 1, 'title' => 'Stolen', 'body' => 'x'])->assertNotFound();
        $this->assertSame('Summary', $note->fresh()->title);
        $this->assertNull($item->fresh()->done_at);

        // Another workspace's route never reaches this account.
        $this->get('/sample-beta/study')->assertNotFound();
        $this->post('/sample-beta/study/item-delete', ['id' => $item->id])->assertNotFound();

        $this->signIn($first);
        $this->post('/sample-alpha/study/item-toggle', ['id' => $item->id])->assertRedirect();
        $this->assertNotNull($item->fresh()->done_at);
        $this->assertSame(1, StudyDay::forTenant($tenant)->where('student_profile_id', $first->studentProfile->id)->count());
        $this->post('/sample-alpha/study/item-delete', ['id' => $item->id])->assertRedirect();
        $this->assertNull($item->fresh());
    }

    public function test_cards_sessions_notes_and_grades_follow_their_rules(): void
    {
        $tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
        $tenant->forceFill(['study_tools' => StudyTools::TOOLS])->save();
        [$student] = $this->students($tenant);
        $this->signIn($student);
        $today = StudyTools::today($tenant);

        $this->post('/sample-alpha/study/card-save', ['deck' => 'Verbs', 'front' => 'كتب', 'back' => 'wrote'])->assertRedirect();
        $card = StudyCard::forTenant($tenant)->firstOrFail();
        $this->assertSame([1, $today->toDateString()], [$card->box, $card->due_on->toDateString()]);
        $this->post('/sample-alpha/study/card-review', ['id' => $card->id, 'known' => true])->assertRedirect();
        $this->assertSame([2, $today->addDays(2)->toDateString(), 1], [$card->fresh()->box, $card->fresh()->due_on->toDateString(), $card->fresh()->reviews]);
        $this->post('/sample-alpha/study/card-review', ['id' => $card->id, 'known' => false])->assertRedirect();
        $this->assertSame([1, $today->toDateString()], [$card->fresh()->box, $card->fresh()->due_on->toDateString()]);

        // A repeated submission of the same finished session is recorded once.
        $key = (string) Str::uuid();
        $this->post('/sample-alpha/study/session-log', ['client_key' => $key, 'minutes' => 25, 'subject' => 'Arabic'])->assertRedirect();
        $this->post('/sample-alpha/study/session-log', ['client_key' => strtoupper($key), 'minutes' => 25])->assertRedirect();
        $this->assertSame(1, StudySession::forTenant($tenant)->count());
        $this->postJson('/sample-alpha/study/session-log', ['client_key' => (string) Str::uuid(), 'minutes' => 181])->assertJsonValidationErrors('minutes');

        $this->post('/sample-alpha/study/note-save', ['title' => 'Lesson 1', 'body' => 'First'])->assertRedirectContains('/sample-alpha/study/notes?note=');
        $note = StudyNote::forTenant($tenant)->firstOrFail();
        $this->post('/sample-alpha/study/note-save', ['id' => $note->id, 'revision' => 1, 'title' => 'Lesson 1', 'body' => 'Second'])->assertRedirect();
        $this->postJson('/sample-alpha/study/note-save', ['id' => $note->id, 'revision' => 1, 'title' => 'Lesson 1', 'body' => 'Stale'])->assertJsonValidationErrors('revision');
        $this->assertSame(['Second', 2], [$note->fresh()->body, $note->fresh()->revision]);

        $this->post('/sample-alpha/study/grade-save', ['subject' => 'Math', 'title' => 'Quiz 1', 'score' => '18.5', 'max_score' => '20'])->assertRedirect();
        $this->post('/sample-alpha/study/grade-save', ['subject' => 'Math', 'title' => 'Quiz 2', 'score' => '7', 'max_score' => '10'])->assertRedirect();
        $this->postJson('/sample-alpha/study/grade-save', ['subject' => 'Math', 'title' => 'Bad', 'score' => '21', 'max_score' => '20'])->assertJsonValidationErrors('max_score');
        $this->get('/sample-alpha/study/grades')->assertOk()->assertInertia(fn ($page) => $page->where('averages.0.percent', '85.0')->where('overall', '85.0'));

        $this->get('/sample-alpha/study')->assertOk()->assertInertia(fn ($page) => $page->where('progress.streak', 1)->where('progress.studied_today', true)
            ->where('progress.total_minutes', 25)->where('progress.reviews', 2)->where('dueCards', 1));
    }

    public function test_streaks_count_consecutive_days_and_card_limit_is_enforced(): void
    {
        $tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
        [$student] = $this->students($tenant);
        $profile = $student->studentProfile;
        $today = StudyTools::today($tenant);
        foreach ([1, 2, 3, 5, 6, 7, 8] as $back) {
            (new StudyDay)->forceFill(['tenant_id' => $tenant->id, 'student_profile_id' => $profile->id, 'day' => $today->subDays($back)->toDateString()])->save();
        }
        $progress = StudyTools::progress($tenant, $profile);
        $this->assertSame([3, 4, false], [$progress['streak'], $progress['longest'], $progress['studied_today']]);
        $this->assertTrue(collect($progress['badges'])->firstWhere('key', 'streak_3')['earned']);
        $this->assertFalse(collect($progress['badges'])->firstWhere('key', 'streak_7')['earned']);

        $tenant->forceFill(['study_tools' => ['cards']])->save();
        $rows = [];
        for ($i = 0; $i < StudyTools::LIMITS['cards']; $i++) {
            $rows[] = ['tenant_id' => $tenant->id, 'student_profile_id' => $profile->id, 'deck' => 'D', 'front' => 'f'.$i, 'back' => 'b', 'box' => 1, 'due_on' => $today->toDateString(), 'created_at' => now(), 'updated_at' => now()];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            StudyCard::query()->insert($chunk);
        }
        $this->signIn($student);
        $this->postJson('/sample-alpha/study/card-save', ['deck' => 'D', 'front' => 'over', 'back' => 'b'])->assertJsonValidationErrors('front');
    }
}
