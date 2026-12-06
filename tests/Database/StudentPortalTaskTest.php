<?php

namespace Tests\Database;

use App\Actions\ManageEnrollments;
use App\Models\ClassSession;
use App\Models\PlatformAdmin;
use App\Models\SessionRosterEntry;
use App\Models\StudentProfile;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\TaskAssignmentChange;
use App\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StudentPortalTaskTest extends TestCase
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
        $this->travelTo(Carbon::parse('2026-11-09 12:00:00', 'UTC'));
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

    private function data(): array
    {
        return ['title_ar' => 'مهمة فردية للمراجعة', 'title_en' => 'Personal revision task', 'description_ar' => 'راجع المسائل.', 'description_en' => 'Review the problems.',
            'priority' => 'high', 'due_at' => '2026-11-10T18:00:00Z', 'group_ids' => [$this->tenant->groups()->orderBy('id')->firstOrFail()->id], 'student_ids' => [$this->student->id]];
    }

    private function create(?array $data = null, bool $publish = true): Task
    {
        $this->teacher();
        $id = $this->postJson('/sample-alpha/tasks', $data ?? $this->data())->assertOk()->json('url');
        $task = Task::findOrFail((int) basename($id));
        if ($publish) {
            $this->postJson('/sample-alpha/tasks/'.$task->id.'/publish', ['confirmed' => true])->assertOk();
        }

        return $task->fresh();
    }

    private function assignment(Task $task): TaskAssignment
    {
        return $task->assignments()->where('student_profile_id', $this->student->id)->firstOrFail();
    }

    private function url(TaskAssignment $assignment): string
    {
        return '/sample-alpha/tasks/'.$assignment->task_id.'/assignments/'.$assignment->id;
    }

    public function test_student_header_uses_only_own_private_photo_and_account_shows_reserved_portfolio_handle(): void
    {
        $this->student->forceFill(['photo_path' => 'student-photos/'.$this->tenant->id.'/'.$this->student->id.'/test.png'])->save();
        $this->learner();
        $profile = '/sample-alpha/'.$this->student->slug;
        $this->get($profile.'/account')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('studentViewer.avatar_url', $profile.'/photo')
            ->where('studentViewer.name.en', $this->student->user->name_en)
            ->missing('studentViewer.photo_path')->missing('studentViewer.mobile')
            ->where('student.portfolio_url', null)->where('student.portfolio_published', false));
        $this->get('/sample-alpha/tasks')->assertOk()->assertInertia(fn (Assert $p) => $p->where('studentViewer.avatar_url', $profile.'/photo'));
        $this->postJson('/sample-alpha/portfolio/settings', ['handle' => 'own-portfolio-test', 'name_ar' => 'طالب', 'name_en' => 'Learner',
            'headline_ar' => 'متعلم', 'headline_en' => 'Learning', 'bio_ar' => 'نبذة', 'bio_en' => 'About', 'skills' => [], 'services' => [],
            'brand_mode' => 'text', 'brand_label' => 'L', 'published' => false, 'expected_revision' => 0])->assertOk();
        $this->get($profile.'/account')->assertOk()->assertInertia(fn (Assert $p) => $p->where('student.portfolio_url', '/own-portfolio-test')->where('student.portfolio_published', false));
        $this->get('/own-portfolio-test')->assertNotFound();
        $this->get('/sample-beta/tasks')->assertNotFound();
        $this->teacher();
        $this->get('/sample-alpha/tasks')->assertOk()->assertInertia(fn (Assert $p) => $p->where('studentViewer', null));
    }

    public function test_group_and_selected_student_targets_are_deduplicated_snapshots_and_drafts_are_private(): void
    {
        $task = $this->create(null, false);
        $this->learner();
        $this->get('/sample-alpha/tasks/'.$task->id)->assertNotFound();
        $this->teacher();
        $this->postJson('/sample-alpha/tasks/'.$task->id.'/publish', ['confirmed' => true])->assertOk();
        $this->assertSame(2, $task->assignments()->count());
        $this->learner();
        $this->get('/sample-alpha/tasks/'.$task->id)->assertOk()->assertInertia(fn (Assert $p) => $p->has('assignments.data', 1)->where('counts', null)->missing('assignments.data.0.name')->missing('assignments.data.0.student_profile_id'));
        $this->get('/sample-alpha/tasks')->assertOk()->assertInertia(fn (Assert $p) => $p->missing('tasks.data.0.total')->missing('tasks.data.0.done'));
    }

    public function test_only_student_owner_can_change_progress_with_idempotent_retries_and_revisioned_history(): void
    {
        $task = $this->create();
        $a = $this->assignment($task);
        $this->learner();
        $this->postJson($this->url($a).'/progress', ['status' => 'in_progress', 'expected_revision' => 1])->assertOk();
        $this->postJson($this->url($a).'/progress', ['status' => 'in_progress', 'expected_revision' => 1])->assertOk();
        $this->assertSame(1, $a->changes()->count());
        $this->postJson($this->url($a).'/progress', ['status' => 'done', 'expected_revision' => 1])->assertConflict();
        $this->postJson($this->url($a).'/progress', ['status' => 'done', 'expected_revision' => 2])->assertOk();
        $this->assertNotNull($a->fresh()->completed_at);
        $this->postJson($this->url($a).'/progress', ['status' => 'todo', 'expected_revision' => 3])->assertOk();
        $this->assertNull($a->fresh()->completed_at);
        $this->assertSame(3, $a->changes()->count());
        $this->get($this->url($a).'/history')->assertOk()->assertJsonCount(3, 'changes.data');
        $this->teacher();
        $this->postJson($this->url($a).'/progress', ['status' => 'done', 'expected_revision' => 4])->assertForbidden();
    }

    public function test_peer_and_cross_tenant_assignments_and_mutations_cannot_be_accessed(): void
    {
        $task = $this->create();
        $peer = $task->assignments()->where('student_profile_id', '!=', $this->student->id)->firstOrFail();
        $this->learner();
        $this->postJson($this->url($peer).'/progress', ['status' => 'done', 'expected_revision' => 1])->assertForbidden();
        $this->get($this->url($peer).'/history')->assertNotFound();
        $foreign = Tenant::whereSlug('sample-beta')->firstOrFail()->tasks()->firstOrFail();
        $this->get('/sample-alpha/tasks/'.$foreign->id)->assertNotFound();
        $this->postJson('/sample-alpha/tasks/'.$task->id.'/archive', ['confirmed' => true])->assertForbidden();
        $this->get('/sample-alpha/tasks/create')->assertForbidden();
        $this->teacher();
        $data = $this->data();
        $data['student_ids'] = [Tenant::whereSlug('sample-beta')->firstOrFail()->studentProfiles()->firstOrFail()->id];
        $this->postJson('/sample-alpha/tasks', $data)->assertUnprocessable();
    }

    public function test_enrollment_withdrawal_preserves_assignment_progress_and_history(): void
    {
        $task = $this->create();
        $a = $this->assignment($task);
        $this->learner();
        $this->postJson($this->url($a).'/progress', ['status' => 'done', 'expected_revision' => 1])->assertOk();
        app(ManageEnrollments::class)->replace($this->student, []);
        $this->get('/sample-alpha/tasks/'.$task->id)->assertOk();
        $this->assertSame('done', $a->fresh()->progress_status);
        $this->assertSame(1, $a->changes()->count());
        $this->assertNull($a->fresh()->revoked_at);
    }

    public function test_individual_additional_tasks_publish_without_group_membership_and_published_history_cannot_be_replaced(): void
    {
        $data = $this->data();
        $data['group_ids'] = [];
        $task = $this->create($data, false);
        $data['edit_revision'] = $task->edit_revision;
        $data['priority'] = 'low';
        $this->postJson('/sample-alpha/tasks/'.$task->id.'/update', $data)->assertOk();
        $this->postJson('/sample-alpha/tasks/'.$task->id.'/publish', ['confirmed' => true])->assertOk();
        $this->assertSame(1, $task->assignments()->count());
        $data['edit_revision'] = $task->fresh()->edit_revision;
        $this->postJson('/sample-alpha/tasks/'.$task->id.'/update', $data)->assertUnprocessable();
        $this->assertSame(1, $task->assignments()->count());
    }

    public function test_archived_revoked_and_inactive_records_block_student_progress_and_guests_redirect(): void
    {
        $task = $this->create();
        $a = $this->assignment($task);
        $this->learner();
        $a->forceFill(['revoked_at' => now()])->save();
        $this->get('/sample-alpha/tasks/'.$task->id)->assertNotFound();
        $this->postJson($this->url($a).'/progress', ['status' => 'done', 'expected_revision' => 1])->assertForbidden();
        $a->forceFill(['revoked_at' => null])->save();
        $this->teacher();
        $this->postJson('/sample-alpha/tasks/'.$task->id.'/archive', ['confirmed' => true])->assertOk();
        $this->learner();
        $this->get('/sample-alpha/tasks/'.$task->id)->assertNotFound();
        auth()->guard('web')->logout();
        $this->get('/sample-alpha/tasks')->assertRedirect('/sample-alpha/login');
    }

    public function test_dashboard_exposes_only_own_published_grades_and_uses_a_valid_weighted_average(): void
    {
        foreach ($this->student->assessmentResults()->with('assessment')->get() as $r) {
            $r->forceFill(['mark' => $r->assessment_mode->value === 'online' ? '8.00' : '11.25', 'published_at' => now()->subMinute()])->save();
            $r->assessment->forceFill(['results_published_at' => now()->subMinute()])->save();
        }
        $this->student->forceFill(['teacher_notes' => 'PRIVATE-STAFF-NOTE', 'guardian_name' => 'PRIVATE-GUARDIAN'])->save();
        $this->learner();
        $this->get('/sample-alpha/learner-1')->assertOk()->assertInertia(fn (Assert $p) => $p->component('StudentDashboard')->where('dashboard.average', '64.17')->has('dashboard.grades', 2)
            ->missing('student.teacher_notes')->missing('student.guardian_name')->missing('dashboard.students')->missing('dashboard.questions'))
            ->assertDontSee('PRIVATE-STAFF-NOTE')->assertDontSee('PRIVATE-GUARDIAN')->assertDontSee('Fictional Learner 2');
        $this->student->assessmentResults()->update(['published_at' => null]);
        $this->get('/sample-alpha/learner-1/overview')->assertInertia(fn (Assert $p) => $p->where('dashboard.average', null)->has('dashboard.grades', 0));
    }

    public function test_upcoming_sessions_require_own_roster_current_enrollment_and_are_ordered_by_time(): void
    {
        $group = $this->tenant->groups()->orderBy('id')->firstOrFail();
        foreach ([3, 1] as $hours) {
            $s = ClassSession::factory()->forTenant($this->tenant)->create(['group_id' => $group->id, 'starts_at' => now()->addHours($hours), 'ends_at' => now()->addHours($hours + 1)]);
            SessionRosterEntry::factory()->forTenant($this->tenant)->create(['class_session_id' => $s->id, 'student_profile_id' => $this->student->id]);
        }
        $this->learner();
        $this->get('/sample-alpha/learner-1')->assertInertia(fn (Assert $p) => $p->has('dashboard.lessons', 2)->where('dashboard.lessons.0.date', now()->addHour()->toIso8601String()));
        app(ManageEnrollments::class)->replace($this->student, []);
        $this->get('/sample-alpha/learner-1')->assertInertia(fn (Assert $p) => $p->has('dashboard.lessons', 0));
    }

    public function test_dashboard_and_task_rosters_have_bounded_queries_and_payloads_without_n_plus_one(): void
    {
        $task = $this->create();
        $this->learner();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $response = $this->get('/sample-alpha/learner-1')->assertOk();
        $small = count(DB::getQueryLog());
        DB::disableQueryLog();
        for ($i = 0; $i < 20; $i++) {
            TaskAssignment::factory()->forTenant($this->tenant)->create(['student_profile_id' => $this->student->id,
                'task_id' => Task::factory()->forTenant($this->tenant)->create(['status' => 'published', 'published_at' => now()])->id]);
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        $large = $this->get('/sample-alpha/learner-1')->assertOk()->assertInertia(fn (Assert $p) => $p->has('dashboard.tasks', 5));
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertLessThanOrEqual($small + 1, $count);
        $this->assertLessThanOrEqual(42, $count);
        $this->assertLessThan(100000, strlen($large->getContent()));
        $this->assertNotNull(TaskAssignmentChange::factory()->forTenant($this->tenant)->create()->id);
    }

    public function test_admin_uses_explicit_tenant_context_without_impersonation_and_cannot_set_student_progress(): void
    {
        $task = $this->create();
        $a = $this->assignment($task);
        $admin = PlatformAdmin::firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($admin, 'admin')->withSession(['identity.admin.version' => $admin->auth_version]);
        $this->get('/admin/tenants/'.$this->tenant->id.'/tasks/'.$task->id)->assertOk();
        $this->postJson('/admin/tenants/'.$this->tenant->id.'/tasks/'.$task->id.'/assignments/'.$a->id.'/progress', ['status' => 'done', 'expected_revision' => 1])->assertForbidden();
        $this->get('/admin/tenants/'.Tenant::whereSlug('sample-beta')->firstOrFail()->id.'/tasks/'.$task->id)->assertNotFound();
    }
}
