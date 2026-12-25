<?php

namespace Tests\Database;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\PlatformAdmin;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AssessmentWorkflowTest extends TestCase
{
    private Tenant $tenant;

    private User $owner;

    private StudentProfile $student;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_MYSQL_SCHEMA_TESTS') !== '1') {
            $this->markTestSkipped('Requires an owned disposable MySQL database.');
        }
        $this->assertMatchesRegularExpression('/^othtas_schema_test_[a-z0-9_]+$/', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        $this->travelTo(Carbon::parse('2026-11-07 14:00:00', 'UTC'));
        $this->beforeApplicationDestroyed(fn () => $this->travelBack());
        $this->tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
        $this->owner = $this->tenant->owner;
        $this->student = $this->tenant->studentProfiles()->orderBy('id')->firstOrFail();
        $this->owner->forceFill(['must_change_password' => false])->save();
        $this->student->user->forceFill(['must_change_password' => false])->save();
        $this->teacher();
    }

    private function teacher(): void
    {
        $this->actingAs($this->owner, 'web')->withSession(['identity.web.version' => $this->owner->auth_version]);
    }

    private function learner(?StudentProfile $student = null): void
    {
        $user = ($student ?? $this->student)->user;
        $user->forceFill(['must_change_password' => false])->save();
        $this->actingAs($user, 'web')->withSession(['identity.web.version' => $user->auth_version]);
    }

    private function data(string $mode = 'online'): array
    {
        $option = fn (string $value, bool $correct) => ['label_ar' => $value, 'label_en' => $value, 'is_correct' => $correct];

        return ['title_ar' => 'تقييم التحقق', 'title_en' => 'Verified assessment', 'instructions_ar' => 'اقرأ ثم أجب.', 'instructions_en' => 'Read then answer.',
            'group_id' => $this->tenant->groups()->orderBy('id')->firstOrFail()->id, 'group_ids' => [$this->tenant->groups()->orderBy('id')->firstOrFail()->id], 'student_ids' => [],
            'mode' => $mode, 'maximum_mark' => '2.00', 'duration_minutes' => $mode === 'online' ? 30 : null, 'allowed_attempts' => 2,
            'opens_at' => $mode === 'online' ? '2026-11-07T13:00:00Z' : null, 'closes_at' => $mode === 'online' ? '2026-11-07T16:00:00Z' : null,
            'questions' => $mode === 'online' ? [
                ['type' => 'mcq', 'prompt_ar' => 'اختر الإجابة', 'prompt_en' => 'Choose an answer', 'maximum_mark' => '0.10', 'options' => [$option('A', true), $option('B', false)]],
                ['type' => 'true_false', 'prompt_ar' => 'صح أم خطأ', 'prompt_en' => 'True or false', 'maximum_mark' => '0.20', 'options' => [$option('True', true), $option('False', false)]],
                ['type' => 'short_answer', 'prompt_ar' => 'فسّر الإجابة', 'prompt_en' => 'Explain your answer', 'maximum_mark' => '1.70', 'options' => []],
            ] : []];
    }

    private function create(?array $data = null, bool $publish = true): Assessment
    {
        $this->teacher();
        $id = $this->postJson('/sample-alpha/exams', $data ?? $this->data())->assertOk()->json('id');
        if ($publish) {
            $this->postJson('/sample-alpha/exams/'.$id.'/publish', ['confirmed' => true])->assertOk();
        }

        return Assessment::findOrFail($id);
    }

    private function start(Assessment $exam): AssessmentAttempt
    {
        $this->learner();

        return AssessmentAttempt::findOrFail($this->postJson('/sample-alpha/exams/'.$exam->id.'/start', ['confirmed' => true])->assertOk()->json('id'));
    }

    private function url(AssessmentAttempt $a): string
    {
        return '/sample-alpha/exams/'.$a->assessment_id.'/attempts/'.$a->id;
    }

    private function answers(Assessment $exam, bool $correct = true, ?string $text = null): array
    {
        return $exam->questions()->orderBy('position')->with('options')->get()->map(fn ($q) => ['question_id' => $q->id,
            'question_option_id' => $q->type->value === 'short_answer' ? null : $q->options->firstWhere('is_correct', $correct)->id,
            'answer_text' => $q->type->value === 'short_answer' ? $text : null])->all();
    }

    public function test_main_group_is_optional_and_must_belong_to_the_workspace_when_given(): void
    {
        $exam = $this->create([...$this->data(), 'group_id' => null]);
        $this->assertNull($exam->group_id);
        $this->postJson('/sample-alpha/exams', [...$this->data(), 'group_id' => Tenant::whereSlug('sample-beta')->firstOrFail()->groups()->firstOrFail()->id])->assertUnprocessable();
    }

    public function test_draft_editing_publish_validation_and_immutable_version_copy_preserve_history(): void
    {
        $data = $this->data();
        $data['maximum_mark'] = '3.00';
        $e = $this->create($data, false);
        $this->postJson('/sample-alpha/exams/'.$e->id.'/publish', ['confirmed' => true])->assertUnprocessable();
        $data['maximum_mark'] = '2.00';
        $data['edit_revision'] = $e->edit_revision;
        $data['questions'] = array_reverse($data['questions']);
        $this->postJson('/sample-alpha/exams/'.$e->id.'/update', $data)->assertOk();
        $this->assertSame('short_answer', $e->questions()->orderBy('position')->firstOrFail()->type->value);
        $this->postJson('/sample-alpha/exams/'.$e->id.'/publish', ['confirmed' => true])->assertOk();
        $ids = $e->questions()->pluck('id')->all();
        $this->postJson('/sample-alpha/exams/'.$e->id.'/update', $data)->assertUnprocessable();
        $copy = $this->postJson('/sample-alpha/exams/'.$e->id.'/revise', ['confirmed' => true])->assertOk()->json('id');
        $this->assertNotEquals($e->id, $copy);
        $this->assertSame(2, Assessment::findOrFail($copy)->version);
        $this->assertSame($ids, $e->questions()->pluck('id')->all());
        $this->assertNull(Assessment::findOrFail($copy)->published_at);
    }

    public function test_assignment_scopes_student_pages_and_never_exposes_keys_or_unreleased_marks(): void
    {
        $data = $this->data();
        $data['group_ids'] = [];
        $data['student_ids'] = [$this->student->id];
        $e = $this->create($data);
        $a = $this->start($e);
        $this->get('/sample-alpha/exams/'.$e->id)->assertOk()->assertInertia(fn (Assert $p) => $p->has('questions', 0)->where('results', null));
        $this->get($this->url($a))->assertOk()->assertInertia(fn (Assert $p) => $p->missing('questions.0.options.0.is_correct')->missing('questions.0.grading_notes')->where('answers', []));
        $peer = $this->tenant->studentProfiles()->where('id', '!=', $this->student->id)->firstOrFail();
        $this->learner($peer);
        $this->get('/sample-alpha/exams/'.$e->id)->assertNotFound();
        $this->get($this->url($a))->assertNotFound();
        $this->postJson($this->url($a).'/submit', ['expected_revision' => 0, 'answers' => [], 'confirmed' => true])->assertForbidden();
    }

    public function test_objective_scoring_uses_exact_decimals_and_duplicate_submission_is_idempotent(): void
    {
        $e = $this->create();
        $a = $this->start($e);
        $payload = ['expected_revision' => 0, 'answers' => $this->answers($e), 'confirmed' => true];
        $this->postJson($this->url($a).'/submit', $payload)->assertOk();
        $this->postJson($this->url($a).'/submit', $payload)->assertOk();
        $this->assertSame('0.30', $e->results()->firstOrFail()->mark);
        $this->assertSame(1, $e->results()->count());
        $this->assertSame('graded', $a->fresh()->status->value);
        $this->assertSame(3, $a->answers()->count());
    }

    public function test_repeated_starts_resume_and_best_fully_graded_attempt_is_the_single_final_result(): void
    {
        $e = $this->create();
        $a = $this->start($e);
        $this->assertSame($a->id, $this->start($e)->id);
        $this->postJson($this->url($a).'/submit', ['expected_revision' => 0, 'answers' => $this->answers($e), 'confirmed' => true])->assertOk();
        $b = $this->start($e);
        $this->assertSame(2, $b->attempt_number);
        $this->postJson($this->url($b).'/submit', ['expected_revision' => 0, 'answers' => $this->answers($e, false), 'confirmed' => true])->assertOk();
        $this->assertSame(1, $e->results()->count());
        $this->assertSame($a->id, $e->results()->firstOrFail()->assessment_attempt_id);
        $this->postJson('/sample-alpha/exams/'.$e->id.'/start', ['confirmed' => true])->assertUnprocessable();
        $this->assertSame(2, $e->attempts()->count());
    }

    public function test_optimistic_answer_revisions_reject_stale_tabs_and_foreign_options_transactionally(): void
    {
        $e = $this->create();
        $a = $this->start($e);
        $this->postJson($this->url($a).'/save', ['expected_revision' => 0, 'answers' => $this->answers($e)])->assertOk()->assertJsonPath('revision', 1);
        $this->postJson($this->url($a).'/save', ['expected_revision' => 0, 'answers' => $this->answers($e, false)])->assertConflict();
        $this->postJson($this->url($a).'/submit', ['expected_revision' => 0, 'answers' => [], 'confirmed' => true])->assertConflict();
        $invalid = $this->answers($e);
        $invalid[0]['question_option_id'] = $invalid[1]['question_option_id'];
        $this->postJson($this->url($a).'/save', ['expected_revision' => 1, 'answers' => $invalid])->assertUnprocessable();
        $this->assertSame(1, $a->fresh()->save_revision);
        $this->assertSame('in_progress', $a->fresh()->status->value);
    }

    public function test_opening_closing_duration_and_late_edits_are_enforced_on_the_server(): void
    {
        $data = $this->data();
        $data['opens_at'] = '2026-11-07T15:00:00Z';
        $e = $this->create($data);
        $this->learner();
        $this->postJson('/sample-alpha/exams/'.$e->id.'/start', ['confirmed' => true])->assertUnprocessable();
        $this->travelTo(Carbon::parse('2026-11-07 15:50:00', 'UTC'));
        $a = $this->start($e);
        $this->assertSame('2026-11-07 16:00:00', $a->deadline_at->format('Y-m-d H:i:s'));
        $this->postJson($this->url($a).'/save', ['expected_revision' => 0, 'answers' => $this->answers($e)])->assertOk();
        $this->travel(10)->minutes();
        $this->postJson($this->url($a).'/submit', ['expected_revision' => 1, 'answers' => $this->answers($e, false), 'confirmed' => true])->assertOk()->assertJsonPath('expired', true);
        $this->assertSame('0.30', $e->results()->firstOrFail()->mark);
        $this->postJson('/sample-alpha/exams/'.$e->id.'/start', ['confirmed' => true])->assertUnprocessable();
    }

    public function test_scheduler_finalizes_saved_answers_without_a_get_mutating_the_attempt(): void
    {
        $e = $this->create();
        $a = $this->start($e);
        $this->travel(31)->minutes();
        $this->get($this->url($a))->assertOk();
        $this->assertNull($a->fresh()->submitted_at);
        $this->artisan('assessments:expire')->assertSuccessful();
        $this->assertNotNull($a->fresh()->submitted_at);
        $this->assertSame('0.00', $e->results()->firstOrFail()->mark);
        $this->artisan('assessments:expire')->assertSuccessful();
        $this->assertSame(1, $e->results()->count());
    }

    public function test_short_answers_need_manual_review_and_results_require_explicit_release_then_can_be_hidden(): void
    {
        $e = $this->create();
        $a = $this->start($e);
        $this->postJson($this->url($a).'/submit', ['expected_revision' => 0, 'answers' => $this->answers($e, true, 'My written explanation.'), 'confirmed' => true])->assertOk();
        $this->assertNull($a->fresh()->graded_at);
        $this->assertSame(0, $e->results()->count());
        $this->teacher();
        $this->postJson('/sample-alpha/exams/'.$e->id.'/release', ['confirmed' => true])->assertUnprocessable();
        $this->postJson('/sample-alpha/exams/'.$e->id.'/close', ['confirmed' => true])->assertOk();
        $this->postJson('/sample-alpha/exams/'.$e->id.'/release', ['confirmed' => true])->assertUnprocessable();
        $q = $e->questions()->where('type', 'short_answer')->firstOrFail();
        $this->postJson($this->url($a).'/grade', ['expected_revision' => 1, 'grades' => [['question_id' => $q->id, 'mark' => '1.25', 'feedback' => 'Clear reasoning.']], 'confirmed' => true])->assertOk();
        $this->assertSame('1.55', $e->results()->firstOrFail()->mark);
        $this->learner();
        $this->get('/sample-alpha/exams/'.$e->id)->assertInertia(fn (Assert $p) => $p->where('results', null));
        $this->get($this->url($a))->assertInertia(fn (Assert $p) => $p->where('answers.2.mark', null)->missing('questions.0.options.0.is_correct'));
        $this->teacher();
        $this->postJson('/sample-alpha/exams/'.$e->id.'/release', ['confirmed' => true])->assertOk();
        $this->learner();
        $this->get('/sample-alpha/exams/'.$e->id)->assertInertia(fn (Assert $p) => $p->where('results.data.0.mark', '1.55'));
        $this->get($this->url($a))->assertInertia(fn (Assert $p) => $p->where('answers.2.mark', '1.25')->missing('questions.0.options.0.is_correct'));
        $this->teacher();
        $this->postJson('/sample-alpha/exams/'.$e->id.'/hide', ['confirmed' => true])->assertOk();
        $this->learner();
        $this->get('/sample-alpha/exams/'.$e->id)->assertInertia(fn (Assert $p) => $p->where('results', null));
    }

    public function test_expired_last_attempt_is_finalized_when_start_is_retried_and_ties_keep_the_first_attempt(): void
    {
        $data = $this->data();
        $data['allowed_attempts'] = 1;
        $e = $this->create($data);
        $a = $this->start($e);
        $this->travel(31)->minutes();
        $this->assertSame($a->id, $this->start($e)->id);
        $this->assertNotNull($a->fresh()->submitted_at);
        $this->assertSame(1, $e->results()->count());
        $e = $this->create();
        $first = $this->start($e);
        $this->postJson($this->url($first).'/submit', ['expected_revision' => 0, 'answers' => $this->answers($e), 'confirmed' => true])->assertOk();
        $second = $this->start($e);
        $this->postJson($this->url($second).'/submit', ['expected_revision' => 0, 'answers' => $this->answers($e), 'confirmed' => true])->assertOk();
        $this->assertSame($first->id, $e->results()->firstOrFail()->assessment_attempt_id);
    }

    public function test_manual_grades_are_bounded_authorized_and_corrections_hide_released_results(): void
    {
        $e = $this->create($this->data('manual'));
        $payload = ['student_id' => $this->student->id, 'mark' => '2.01', 'expected_revision' => $e->edit_revision, 'confirmed' => true];
        $this->postJson('/sample-alpha/exams/'.$e->id.'/manual', $payload)->assertUnprocessable();
        $payload['mark'] = '1.75';
        $this->postJson('/sample-alpha/exams/'.$e->id.'/manual', $payload)->assertOk();
        $this->postJson('/sample-alpha/exams/'.$e->id.'/manual', $payload)->assertConflict();
        $this->postJson('/sample-alpha/exams/'.$e->id.'/release', ['confirmed' => true])->assertOk();
        $payload['expected_revision'] = $e->fresh()->edit_revision;
        $payload['mark'] = '0.00';
        $this->postJson('/sample-alpha/exams/'.$e->id.'/manual', $payload)->assertOk();
        $this->assertNull($e->fresh()->results_published_at);
        $this->assertSame('0.00', $e->results()->firstOrFail()->mark);
        $this->get('/sample-alpha/exams/'.$e->id.'/export')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->learner();
        $this->postJson('/sample-alpha/exams/'.$e->id.'/manual', $payload)->assertForbidden();
    }

    public function test_cross_tenant_routes_assignments_attempts_and_teacher_mutations_fail_closed(): void
    {
        $e = $this->create();
        $a = $this->start($e);
        $this->teacher();
        $foreign = Tenant::whereSlug('sample-beta')->firstOrFail();
        $foreignExam = $foreign->assessments()->firstOrFail();
        $this->get('/sample-alpha/exams/'.$foreignExam->id)->assertNotFound();
        $this->postJson('/sample-alpha/exams/'.$foreignExam->id.'/close', ['confirmed' => true])->assertNotFound();
        $data = $this->data();
        $data['group_ids'] = [$foreign->groups()->firstOrFail()->id];
        $this->postJson('/sample-alpha/exams', $data)->assertUnprocessable();
        $this->learner();
        $this->get('/sample-alpha/exams/create')->assertForbidden();
        $this->postJson('/sample-alpha/exams/'.$e->id.'/release', ['confirmed' => true])->assertForbidden();
        $this->postJson($this->url($a).'/grade', ['expected_revision' => 0, 'grades' => [], 'confirmed' => true])->assertForbidden();
        $this->get('/sample-alpha/exams/'.$e->id.'/export')->assertForbidden();
        $this->assertNull($a->fresh()->submitted_at);
    }

    public function test_separate_admin_guard_can_manage_explicit_tenant_but_cannot_take_a_student_attempt(): void
    {
        $e = $this->create();
        $admin = PlatformAdmin::firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($admin, 'admin')->withSession(['identity.admin.version' => $admin->auth_version]);
        $base = '/admin/tenants/'.$this->tenant->id.'/exams/'.$e->id;
        $this->get($base)->assertOk();
        $this->postJson($base.'/close', ['confirmed' => true])->assertOk();
        $this->postJson($base.'/start', ['confirmed' => true])->assertForbidden();
        $this->assertSame(0, $e->attempts()->count());
    }

    public function test_guest_and_inactive_workspace_cannot_read_private_exams(): void
    {
        $e = $this->create();
        auth()->guard('web')->logout();
        $this->get('/sample-alpha/exams/'.$e->id)->assertRedirect('/sample-alpha/login');
        $this->teacher();
        $this->tenant->forceFill(['status' => 'suspended'])->save();
        $this->get('/sample-alpha/exams/'.$e->id)->assertNotFound();
    }
}
