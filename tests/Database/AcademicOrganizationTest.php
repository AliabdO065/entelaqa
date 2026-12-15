<?php

namespace Tests\Database;

use App\Models\ClassSession;
use App\Models\Group;
use App\Models\GroupSchedule;
use App\Models\PlatformAdmin;
use App\Models\SchoolYear;
use App\Models\Tenant;
use App\Models\Term;
use App\Models\User;
use App\Support\LessonTime;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AcademicOrganizationTest extends TestCase
{
    private Tenant $tenant;

    private Tenant $other;

    private User $owner;

    private SchoolYear $year;

    private Term $term;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_MYSQL_SCHEMA_TESTS') !== '1') {
            $this->markTestSkipped('Requires an owned disposable MySQL database.');
        }
        $this->assertMatchesRegularExpression('/^othtas_schema_test_[a-z0-9_]+$/', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        $this->travelTo(Carbon::parse('2027-01-01 00:00:00', 'UTC'));
        $this->beforeApplicationDestroyed(fn () => $this->travelBack());
        config(['hashing.bcrypt.rounds' => 4]);
        $this->tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
        $this->other = Tenant::whereSlug('sample-beta')->firstOrFail();
        $this->owner = $this->tenant->owner;
        $this->owner->forceFill(['must_change_password' => false])->save();
        $this->actingAs($this->owner)->withSession(['identity.web.version' => $this->owner->auth_version]);
        $this->year = SchoolYear::factory()->forTenant($this->tenant)->create(['starts_on' => '2027-01-01', 'ends_on' => '2027-12-31']);
        $this->term = Term::factory()->forTenant($this->tenant)->create(['school_year_id' => $this->year->id, 'starts_on' => '2027-01-01', 'ends_on' => '2027-06-30']);
    }

    private function group(array $extra = []): Group
    {
        $response = $this->postJson('/sample-alpha/groups', [...$this->groupData(), ...$extra])->assertOk();

        return Group::forTenant($this->tenant)->findOrFail($response->json('id'));
    }

    private function groupData(): array
    {
        return ['name_ar' => 'مجموعة اختبار', 'name_en' => 'Fictional academic group', 'school_year_id' => $this->year->id, 'term_id' => $this->term->id,
            'grade_level_id' => $this->tenant->gradeLevels()->firstOrFail()->id, 'subject_id' => $this->tenant->subjects()->firstOrFail()->id,
            'teacher_id' => $this->owner->id, 'capacity' => 2, 'location' => 'Room A'];
    }

    private function rule(Group $group, array $extra = []): GroupSchedule
    {
        $response = $this->postJson('/sample-alpha/groups/'.$group->id.'/schedules', [...['weekday' => 1, 'local_start' => '16:00', 'local_end' => '17:00', 'effective_from' => '2027-01-04', 'effective_until' => '2027-06-28', 'topic_ar' => 'مراجعة', 'topic_en' => 'Revision', 'location' => 'Room A'], ...$extra])->assertOk();

        return GroupSchedule::forTenant($this->tenant)->findOrFail($response->json('id'));
    }

    public function test_definitions_are_managed_with_scoped_year_term_validation_and_archiving(): void
    {
        $id = $this->postJson('/sample-alpha/academics/subjects', ['name_ar' => 'الكيمياء', 'name_en' => 'Chemistry', 'code' => 'chemistry'])->assertOk()->json('id');
        $this->postJson('/sample-alpha/academics/subjects', ['name_ar' => 'أخرى', 'name_en' => 'Other', 'code' => 'chemistry'])->assertUnprocessable();
        $this->patchJson('/sample-alpha/academics/subjects/'.$id, ['name_ar' => 'كيمياء', 'name_en' => 'Revised chemistry', 'code' => 'chemistry', 'position' => 2])->assertOk();
        $this->postJson('/sample-alpha/academics/subjects/'.$id.'/archive', ['confirmed' => true])->assertOk();
        $this->get('/sample-alpha/academics?kind=subjects&archived=1')->assertInertia(fn (Assert $p) => $p->where('records.data.0.id', $id));
        $this->postJson('/sample-alpha/academics/subjects/'.$id.'/restore', ['confirmed' => true])->assertOk();
        $this->postJson('/sample-alpha/academics/terms', ['name_ar' => 'فصل', 'name_en' => 'Term', 'school_year_id' => $this->year->id, 'starts_on' => '2026-12-31', 'ends_on' => '2027-02-01'])->assertUnprocessable();
        $this->postJson('/sample-alpha/academics/terms', ['name_ar' => 'فصل', 'name_en' => 'Term', 'school_year_id' => $this->other->schoolYears()->firstOrFail()->id, 'starts_on' => '2027-01-01', 'ends_on' => '2027-02-01'])->assertUnprocessable();
    }

    public function test_groups_have_scoped_assignment_capacity_and_preserve_students_when_archived(): void
    {
        $group = $this->group();
        $this->patchJson('/sample-alpha/groups/'.$group->id, [...$this->groupData(), 'capacity' => 3, 'name_en' => 'Updated group'])->assertOk();
        $this->assertSame(3, $group->fresh()->capacity);
        $this->postJson('/sample-alpha/groups', [...$this->groupData(), 'teacher_id' => $this->other->owner->id])->assertUnprocessable();
        $this->postJson('/sample-alpha/groups', [...$this->groupData(), 'term_id' => $this->other->terms()->firstOrFail()->id])->assertUnprocessable();
        $rule = $this->rule($group);
        $this->postJson('/sample-alpha/groups/'.$group->id.'/schedules/'.$rule->id.'/generate', ['from' => '2027-01-04', 'until' => '2027-01-04', 'confirmed' => true])->assertOk();
        $student = $this->tenant->studentProfiles()->firstOrFail();
        $this->postJson('/sample-alpha/groups/'.$group->id.'/enrollments', ['action' => 'enroll', 'student_ids' => [$student->id]])->assertOk();
        $this->postJson('/sample-alpha/groups/'.$group->id.'/archive', ['confirmed' => true])->assertOk();
        $this->assertTrue($group->fresh()->trashed());
        $this->assertFalse($student->fresh()->trashed());
        $this->assertSame('cancelled', $group->classSessions()->firstOrFail()->status);
        $this->postJson('/sample-alpha/groups/'.$group->id.'/restore', ['confirmed' => true])->assertOk();
        $this->assertFalse($group->fresh()->trashed());
    }

    public function test_enrollment_is_idempotent_capacity_checked_and_removal_keeps_accounts_and_history(): void
    {
        $group = $this->group(['capacity' => 1]);
        $students = $this->tenant->studentProfiles()->get();
        $url = '/sample-alpha/groups/'.$group->id.'/enrollments';
        $body = ['action' => 'enroll', 'student_ids' => [$students[0]->id]];
        $this->postJson($url, $body)->assertOk();
        $this->postJson($url, $body)->assertOk();
        $this->assertSame(1, $group->enrollments()->count());
        $this->postJson($url, ['action' => 'enroll', 'student_ids' => [$students[1]->id]])->assertUnprocessable();
        $this->postJson('/sample-alpha/students', ['name_ar' => 'New learner', 'mobile' => '01098765432', 'group_ids' => [$group->id]])->assertUnprocessable();
        $this->assertFalse(User::forTenant($this->tenant)->where('mobile', '+201098765432')->exists());
        $this->postJson($url, ['action' => 'remove', 'student_ids' => [$students[0]->id]])->assertOk();
        $this->assertNotNull($group->enrollments()->firstOrFail()->left_at);
        $this->assertFalse($students[0]->fresh()->trashed());
        $this->postJson($url, ['action' => 'enroll', 'student_ids' => [$students[1]->id]])->assertOk();
        $this->assertSame(2, $group->enrollments()->count());
    }

    public function test_multiple_group_enrollments_and_future_roster_updates_do_not_delete_history(): void
    {
        $one = $this->group();
        $two = $this->group();
        $student = $this->tenant->studentProfiles()->firstOrFail();
        $rule = $this->rule($one);
        $this->postJson('/sample-alpha/groups/'.$one->id.'/schedules/'.$rule->id.'/generate', ['from' => '2027-01-04', 'until' => '2027-01-04', 'confirmed' => true])->assertOk();
        foreach ([$one, $two] as $group) {
            $this->postJson('/sample-alpha/groups/'.$group->id.'/enrollments', ['action' => 'enroll', 'student_ids' => [$student->id]])->assertOk();
        }
        $session = $one->classSessions()->firstOrFail();
        $this->assertSame(1, $session->rosterEntries()->where('student_profile_id', $student->id)->whereNull('withdrawn_at')->count());
        $this->postJson('/sample-alpha/groups/'.$one->id.'/enrollments', ['action' => 'remove', 'student_ids' => [$student->id]])->assertOk();
        $this->assertNotNull($session->rosterEntries()->firstOrFail()->withdrawn_at);
        $this->assertTrue($student->enrollments()->where('group_id', $two->id)->whereNull('left_at')->exists());
    }

    public function test_recurring_generation_is_timezone_correct_bounded_and_never_duplicates_occurrences(): void
    {
        $group = $this->group();
        $rule = $this->rule($group);
        $url = '/sample-alpha/groups/'.$group->id.'/schedules/'.$rule->id.'/generate';
        $data = ['from' => '2027-01-04', 'until' => '2027-01-18', 'confirmed' => true];
        $this->postJson($url, $data)->assertOk()->assertJsonPath('generated', 3);
        $this->postJson($url, $data)->assertOk()->assertJsonPath('generated', 0);
        $this->assertSame(3, $group->classSessions()->count());
        $this->assertSame('14:00', $group->classSessions()->orderBy('starts_at')->firstOrFail()->starts_at->format('H:i'));
        $this->postJson($url, ['from' => '2027-01-04', 'until' => '2027-06-28', 'confirmed' => true])->assertUnprocessable();
        $this->postJson($url, ['from' => '2026-12-28', 'until' => '2027-01-04', 'confirmed' => true])->assertUnprocessable();
    }

    public function test_teacher_classroom_and_manual_lesson_conflicts_are_rejected_transactionally(): void
    {
        $one = $this->group();
        $two = $this->group(['location' => 'Room B']);
        $rule = $this->rule($one);
        $this->postJson('/sample-alpha/groups/'.$two->id.'/schedules', ['weekday' => 1, 'local_start' => '16:30', 'local_end' => '17:30', 'effective_from' => '2027-01-04', 'effective_until' => '2027-02-01', 'topic_ar' => 'مراجعة', 'topic_en' => 'Review'])->assertUnprocessable();
        $manual = ['group_id' => $two->id, 'title_ar' => 'حصة', 'title_en' => 'Lesson', 'date' => '2027-01-11', 'local_start' => '16:00', 'local_end' => '17:00', 'status' => 'scheduled', 'location' => 'Room B'];
        $this->postJson('/sample-alpha/sessions', $manual)->assertUnprocessable();
        // Legacy/imported records can predate application conflict checks.
        ClassSession::factory()->forTenant($this->tenant)->create(['group_id' => $two->id, 'teacher_id' => $this->owner->id, 'starts_at' => '2027-01-11 14:00:00', 'ends_at' => '2027-01-11 15:00:00', 'status' => 'scheduled', 'location' => 'Room B']);
        $this->postJson('/sample-alpha/groups/'.$one->id.'/schedules/'.$rule->id.'/generate', ['from' => '2027-01-04', 'until' => '2027-01-18', 'confirmed' => true])->assertUnprocessable();
        $this->assertSame(0, $one->classSessions()->count());
        $this->assertSame(1, $two->classSessions()->count());
    }

    public function test_student_reads_only_enrolled_groups_and_rostered_lessons_without_peer_names(): void
    {
        $group = $this->group();
        $rule = $this->rule($group);
        $student = $this->tenant->studentProfiles()->firstOrFail();
        $this->postJson('/sample-alpha/groups/'.$group->id.'/enrollments', ['action' => 'enroll', 'student_ids' => [$student->id]])->assertOk();
        $this->postJson('/sample-alpha/groups/'.$group->id.'/schedules/'.$rule->id.'/generate', ['from' => '2027-01-04', 'until' => '2027-01-04', 'confirmed' => true])->assertOk();
        $account = $student->user;
        $account->forceFill(['must_change_password' => false])->save();
        $this->actingAs($account)->withSession(['identity.web.version' => $account->auth_version]);
        $this->get('/sample-alpha/groups/'.$group->id)->assertOk()->assertInertia(fn (Assert $p) => $p->where('roster', null)->where('students', null)->where('options', null)->where('lessons.total', 1));
        $this->get('/sample-alpha/sessions?month=2027-01')->assertOk()->assertInertia(fn (Assert $p) => $p->has('records.data', 1)->where('calendar.3.count', 1));
        $unenrolled = $this->tenant->groups()->whereKeyNot($group->id)->whereDoesntHave('enrollments', fn ($q) => $q->where('student_profile_id', $student->id)->whereNull('left_at'))->first();
        if ($unenrolled) {
            $this->get('/sample-alpha/groups/'.$unenrolled->id)->assertNotFound();
        }
        $this->postJson('/sample-alpha/groups', $this->groupData())->assertForbidden();
        $this->get('/sample-alpha/academics')->assertNotFound();
    }

    public function test_cross_tenant_bindings_and_admin_explicit_context_are_enforced(): void
    {
        $foreign = $this->other->groups()->firstOrFail();
        $this->get('/sample-alpha/groups/'.$foreign->id)->assertNotFound();
        $this->patchJson('/sample-alpha/groups/'.$foreign->id, $this->groupData())->assertNotFound();
        $group = $this->group();
        $this->postJson('/sample-alpha/groups/'.$group->id.'/enrollments', ['action' => 'enroll', 'student_ids' => [$this->other->studentProfiles()->firstOrFail()->id]])->assertUnprocessable();
        $this->get('/sample-beta/groups')->assertNotFound();
        $admin = PlatformAdmin::firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($admin, 'admin')->withSession(['identity.admin.version' => $admin->auth_version]);
        $this->get('/admin/tenants/'.$this->tenant->id.'/groups')->assertOk()->assertInertia(fn (Assert $p) => $p->where('management.admin', true));
        $this->get('/admin/tenants/'.$this->tenant->id.'/groups/'.$foreign->id)->assertNotFound();
        $this->postJson('/admin/tenants/'.$this->tenant->id.'/academics/timezone', ['timezone' => 'Europe/London'])->assertOk();
        $this->assertSame('Europe/London', $this->tenant->fresh()->timezone);
    }

    public function test_timezone_changes_do_not_rewrite_existing_rules_or_session_times_and_dst_is_explicit(): void
    {
        $group = $this->group();
        $rule = $this->rule($group);
        $this->postJson('/sample-alpha/academics/timezone', ['timezone' => 'Europe/London'])->assertOk();
        $this->assertSame('Africa/Cairo', $rule->fresh()->timezone);
        $this->postJson('/sample-alpha/groups/'.$group->id.'/schedules/'.$rule->id.'/generate', ['from' => '2027-01-04', 'until' => '2027-01-04', 'confirmed' => true])->assertOk();
        $this->assertSame('14:00', $group->classSessions()->firstOrFail()->starts_at->format('H:i'));
        foreach ([['2027-03-28', '01:30'], ['2027-10-31', '01:30']] as [$date,$time]) {
            try {
                LessonTime::utc($date, $time, 'Europe/London');
                $this->fail('DST gap or ambiguity must be rejected.');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_enrollment_rejects_legacy_dated_and_weekly_conflicts_without_losing_existing_memberships(): void
    {
        $one = $this->group();
        $two = $this->group();
        $student = $this->tenant->studentProfiles()->firstOrFail();
        $this->postJson('/sample-alpha/groups/'.$one->id.'/enrollments', ['action' => 'enroll', 'student_ids' => [$student->id]])->assertOk();
        foreach ([$one, $two] as $group) {
            ClassSession::factory()->forTenant($this->tenant)->create(['group_id' => $group->id, 'starts_at' => '2027-01-04 14:00:00', 'ends_at' => '2027-01-04 15:00:00', 'status' => 'scheduled']);
        }
        $url = '/sample-alpha/groups/'.$two->id.'/enrollments';
        $body = ['action' => 'enroll', 'student_ids' => [$student->id]];
        $this->postJson($url, $body)->assertUnprocessable();
        $this->assertFalse($two->enrollments()->where('student_profile_id', $student->id)->exists());
        $two->classSessions()->update(['status' => 'cancelled']);
        $this->postJson($url, $body)->assertOk();
        $this->postJson($url, ['action' => 'remove', 'student_ids' => [$student->id]])->assertOk();
        foreach ([$one, $two] as $group) {
            GroupSchedule::factory()->forTenant($this->tenant)->create(['group_id' => $group->id, 'weekday' => 1, 'effective_from' => '2027-01-04', 'effective_until' => '2027-02-01']);
        }
        $this->postJson($url, $body)->assertUnprocessable();
        $this->assertNotNull($two->enrollments()->where('student_profile_id', $student->id)->firstOrFail()->left_at);
        $this->assertTrue($one->enrollments()->where('student_profile_id', $student->id)->whereNull('left_at')->exists());
        $this->assertFalse($student->fresh()->trashed());
    }

    public function test_private_meeting_links_are_encrypted_and_checked_again_at_join(): void
    {
        $group = $this->group();
        $student = $this->tenant->studentProfiles()->firstOrFail();
        $this->postJson('/sample-alpha/groups/'.$group->id.'/enrollments', ['action' => 'enroll', 'student_ids' => [$student->id]])->assertOk();
        $link = 'https://meet.google.com/abc-defg-hij?authuser=0';
        $rule = $this->rule($group, ['meeting_url' => $link]);
        $this->postJson('/sample-alpha/groups/'.$group->id.'/schedules/'.$rule->id.'/generate', ['from' => '2027-01-04', 'until' => '2027-01-04', 'confirmed' => true])->assertOk();
        $lesson = $group->classSessions()->firstOrFail();
        $this->assertSame($link, $lesson->meeting_url);
        $this->assertStringNotContainsString('meet.google.com', DB::table('class_sessions')->where('id', $lesson->id)->value('meeting_url'));
        $url = '/sample-alpha/sessions/'.$lesson->id.'/join';
        $this->get($url)->assertRedirect($link);
        $this->get('/sample-beta/sessions/'.$lesson->id.'/join')->assertNotFound();
        $user = $student->user;
        $user->forceFill(['must_change_password' => false])->save();
        $this->actingAs($user)->withSession(['identity.web.version' => $user->auth_version]);
        $this->get('/sample-alpha/sessions?month=2027-01')->assertOk()->assertInertia(fn (Assert $p) => $p->where('records.data.0.join_url', $url)->missing('records.data.0.meeting_url'));
        $this->get($url)->assertRedirect($link);
        $this->get('/sample-alpha/groups/'.$group->id)->assertOk()->assertInertia(fn (Assert $p) => $p->missing('schedules.data.0.meeting_url'));
        $lesson->forceFill(['status' => 'cancelled', 'cancel_reason' => 'Test cancellation'])->save();
        $this->get($url)->assertNotFound();
        $lesson->forceFill(['status' => 'scheduled'])->save();
        DB::table('enrollments')->where('tenant_id', $this->tenant->id)->where('group_id', $group->id)->where('student_profile_id', $student->id)->update(['left_at' => now()]);
        $this->get($url)->assertNotFound();
    }

    public function test_meeting_links_reject_unsafe_urls_and_student_changes(): void
    {
        $group = $this->group();
        foreach (['http://meet.google.com/test', 'javascript:alert(1)', 'https://user:password@meet.google.com/a', 'https://127.0.0.1/a', 'https://localhost/a'] as $url) {
            $this->postJson('/sample-alpha/groups/'.$group->id.'/schedules', ['weekday' => 1, 'local_start' => '16:00', 'local_end' => '17:00', 'effective_from' => '2027-01-04', 'effective_until' => '2027-01-04', 'topic_ar' => 'Meeting', 'meeting_url' => $url])->assertUnprocessable()->assertJsonValidationErrors('meeting_url');
        }
        $student = $this->tenant->studentProfiles()->firstOrFail()->user;
        $student->forceFill(['must_change_password' => false])->save();
        $this->actingAs($student)->withSession(['identity.web.version' => $student->auth_version]);
        $this->postJson('/sample-alpha/sessions', ['meeting_url' => 'https://meet.google.com/test'])->assertForbidden();
    }
}
