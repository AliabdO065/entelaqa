<?php

namespace Tests\Database;

use App\Models\ActivityLog;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentGroup;
use App\Models\AssessmentRecipient;
use App\Models\AssessmentResult;
use App\Models\AttemptAnswer;
use App\Models\AttendanceChange;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\ContactLead;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\Group;
use App\Models\GroupSchedule;
use App\Models\PlatformActivityLog;
use App\Models\PlatformAdmin;
use App\Models\PlatformContactLead;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\SchoolYear;
use App\Models\SessionRosterEntry;
use App\Models\StudentCard;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\TaskGroup;
use App\Models\TaskSubmission;
use App\Models\Tenant;
use App\Models\Term;
use App\Models\User;
use Database\Seeders\SampleDataSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Runs only against an explicitly selected disposable MySQL verification database. */
class MySqlSchemaTest extends TestCase
{
    private Tenant $alpha;

    private Tenant $beta;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_MYSQL_SCHEMA_TESTS') !== '1') {
            $this->markTestSkipped('Set RUN_MYSQL_SCHEMA_TESTS=1 with a disposable MySQL schema; see docs/SCHEMA_IMPLEMENTATION.md.');
        }
        $database = DB::connection()->getDatabaseName();
        $this->assertMatchesRegularExpression('/^othtas_schema_test_[a-z0-9_]+$/', $database, 'Refusing to test an application database.');
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertStringNotContainsString('MariaDB', DB::selectOne('SELECT VERSION() AS v')->v);
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        $this->alpha = Tenant::where('slug', 'sample-alpha')->firstOrFail();
        $this->beta = Tenant::where('slug', 'sample-beta')->firstOrFail();
    }

    private function reject(callable $operation, int|array $codes): void
    {
        try {
            $operation();
            $this->fail('The database accepted an invalid row.');
        } catch (QueryException $e) {
            $this->assertContains($e->errorInfo[1], (array) $codes);
        }
    }

    private function duplicate(Model $model): void
    {
        $model->replicate()->save();
    }

    public function test_every_tenant_column_is_required_and_relationships_are_composite(): void
    {
        $schema = DB::connection()->getDatabaseName();
        $columns = collect(DB::select('SELECT TABLE_NAME, IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND COLUMN_NAME = ?', [$schema, 'tenant_id']));
        $this->assertGreaterThan(20, $columns->count());
        foreach ($columns as $column) {
            $this->assertSame('NO', $column->IS_NULLABLE, $column->TABLE_NAME);
        }
        $keys = collect(DB::select('SELECT TABLE_NAME, CONSTRAINT_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND REFERENCED_TABLE_NAME IS NOT NULL', [$schema]))->groupBy('CONSTRAINT_NAME');
        $owned = $columns->pluck('TABLE_NAME')->all();
        foreach ($keys as $key) {
            if (in_array($key->first()->REFERENCED_TABLE_NAME, $owned, true)) {
                $this->assertContains('tenant_id', $key->pluck('COLUMN_NAME')->all(), $key->first()->CONSTRAINT_NAME);
            }
        }
        foreach (DB::select('SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?', [$schema]) as $table) {
            $this->assertSame('InnoDB', $table->ENGINE);
        }
        foreach (DB::select("SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, NUMERIC_PRECISION, NUMERIC_SCALE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND (COLUMN_NAME LIKE '%mark' OR DATA_TYPE IN ('float','double'))", [$schema]) as $column) {
            $this->assertSame('decimal', $column->DATA_TYPE);
            $this->assertSame(8, (int) $column->NUMERIC_PRECISION);
            $this->assertSame(2, (int) $column->NUMERIC_SCALE);
        }
    }

    public function test_accounts_and_student_identifiers_are_independent_but_unique_within_a_tenant(): void
    {
        $a = User::forTenant($this->alpha)->where('role', 'student')->firstOrFail();
        $b = User::forTenant($this->beta)->where('mobile', $a->mobile)->firstOrFail();
        $this->assertNotSame($a->id, $b->id);
        $this->assertNotSame($a->password, $b->password);
        $this->assertSame($a->studentProfile->slug, $b->studentProfile->slug);
        $this->reject(fn () => User::factory()->forTenant($this->alpha)->create(['mobile' => $a->mobile]), 1062);
        $this->reject(fn () => $this->duplicate($a->studentProfile), 1062);
        $a->studentProfile->delete();
        $a->delete();
        $this->reject(fn () => User::factory()->forTenant($this->alpha)->create(['mobile' => $a->mobile]), 1062);
        $fresh = User::factory()->forTenant($this->alpha)->create();
        $this->reject(fn () => StudentProfile::factory()->forTenant($this->alpha)->create(['user_id' => $fresh->id, 'slug' => $a->studentProfile()->withTrashed()->first()->slug]), 1062);
        $this->assertSame(2, Enrollment::forTenant($this->alpha)->where('student_profile_id', $a->studentProfile()->withTrashed()->first()->id)->count());
    }

    public function test_reserved_slugs_canonical_mobile_status_and_null_tenants_are_rejected(): void
    {
        foreach (['admin', 'login', 'demo', 'Mixed-Case', "abc\n", '-bad'] as $slug) {
            $this->reject(fn () => Tenant::factory()->create(['slug' => $slug]), 3819);
        }
        $profile = StudentProfile::forTenant($this->alpha)->firstOrFail();
        $this->reject(fn () => DB::table('student_profiles')->where('id', $profile->id)->update(['slug' => 'dashboard']), 3819);
        $owner = $this->alpha->owner;
        $this->reject(fn () => DB::table('users')->where('id', $owner->id)->update(['mobile' => '1234']), 3819);
        $this->reject(fn () => DB::table('users')->where('id', $owner->id)->update(['mobile' => "+9990000001\n"]), 3819);
        $this->reject(fn () => DB::table('users')->where('id', $owner->id)->update(['status' => 'ACTIVE']), 3819);
        $this->reject(fn () => DB::table('users')->where('id', $owner->id)->update(['tenant_id' => null]), 1048);
    }

    public function test_owner_and_student_roles_and_guarded_fields_are_enforced(): void
    {
        $this->reject(fn () => User::factory()->forTenant($this->alpha)->owner()->create(), 1062);
        $this->reject(fn () => StudentProfile::factory()->forTenant($this->alpha)->create(['user_id' => $this->alpha->owner->id]), 1452);
        $user = new User;
        $user->fill(['tenant_id' => $this->beta->id, 'role' => 'owner', 'status' => 'suspended', 'auth_version' => 99, 'password' => 'not-accepted']);
        foreach (['tenant_id', 'role', 'status', 'auth_version', 'password'] as $key) {
            $this->assertArrayNotHasKey($key, $user->getAttributes());
        }
        $student = StudentProfile::forTenant($this->beta)->firstOrFail();
        $this->reject(fn () => StudentProfile::factory()->forTenant($this->alpha)->create(['user_id' => $student->user_id]), 1452);
    }

    public function test_cross_tenant_enrollments_groups_terms_and_targets_fail(): void
    {
        $group = Group::forTenant($this->alpha)->firstOrFail();
        $student = StudentProfile::forTenant($this->beta)->firstOrFail();
        $this->reject(fn () => Enrollment::factory()->forTenant($this->alpha)->create(['group_id' => $group->id, 'student_profile_id' => $student->id]), 1452);
        $this->reject(fn () => $group->fresh()->update(['subject_id' => Subject::forTenant($this->beta)->firstOrFail()->id]), 1452);
        $year = SchoolYear::factory()->forTenant($this->alpha)->create(['starts_on' => '2027-09-01', 'ends_on' => '2028-08-31']);
        $this->reject(fn () => $group->fresh()->update(['school_year_id' => $year->id]), 1452);
        $task = Task::forTenant($this->alpha)->firstOrFail();
        $this->reject(fn () => TaskAssignment::factory()->forTenant($this->alpha)->create(['task_id' => $task->id, 'student_profile_id' => $student->id]), 1452);
        $this->reject(fn () => TaskGroup::factory()->forTenant($this->alpha)->create(['task_id' => $task->id, 'group_id' => Group::forTenant($this->beta)->firstOrFail()->id]), 1452);
    }

    public function test_attendance_requires_a_roster_entry_and_an_owner_or_admin_actor(): void
    {
        $record = AttendanceRecord::forTenant($this->alpha)->firstOrFail();
        $this->reject(fn () => $this->duplicate($record), 1062);
        $new = StudentProfile::factory()->forTenant($this->alpha)->create();
        $this->reject(fn () => AttendanceRecord::factory()->forTenant($this->alpha)->create(['class_session_id' => $record->class_session_id, 'student_profile_id' => $new->id, 'marked_by_user_id' => $this->alpha->owner->id]), 1452);
        $student = StudentProfile::forTenant($this->alpha)->firstOrFail();
        $this->reject(fn () => $record->fresh()->update(['marked_by_user_id' => $student->user_id]), 1452);
        $this->reject(fn () => $record->fresh()->update(['marked_by_user_id' => $this->beta->owner->id]), 1452);
        $this->reject(fn () => $record->fresh()->update(['marked_by_user_id' => null]), 3819);
        $record->update(['marked_by_user_id' => null, 'marked_by_admin_id' => PlatformAdmin::firstOrFail()->id]);
        $this->assertNotNull($record->fresh()->markedByAdmin);
    }

    public function test_answers_cannot_cross_assessments_questions_or_option_ownership(): void
    {
        $answer = AttemptAnswer::forTenant($this->alpha)->whereNotNull('question_option_id')->firstOrFail();
        $other = QuestionOption::forTenant($this->alpha)->where('question_id', '!=', $answer->question_id)->firstOrFail();
        $this->reject(fn () => $answer->fresh()->update(['question_option_id' => $other->id]), 1452);
        $this->reject(fn () => $answer->fresh()->update(['assessment_id' => Assessment::forTenant($this->beta)->where('mode', 'online')->firstOrFail()->id]), 1452);
        $otherAssessment = Assessment::factory()->forTenant($this->alpha)->create();
        $question = Question::factory()->forTenant($this->alpha)->create(['assessment_id' => $otherAssessment->id]);
        $this->reject(fn () => $answer->fresh()->update(['question_id' => $question->id, 'question_option_id' => null]), 1452);
        $this->reject(fn () => $this->duplicate($answer), 1062);
    }

    public function test_short_answers_and_final_decimal_results_are_separate_from_attempts(): void
    {
        $answer = AttemptAnswer::forTenant($this->alpha)->where('question_type', 'short_answer')->firstOrFail();
        $this->assertSame('1.75', $answer->awarded_mark);
        $this->assertNotNull($answer->answer_text);
        $question = $answer->question;
        $this->reject(fn () => QuestionOption::factory()->forTenant($this->alpha)->create(['question_id' => $question->id]), 3819);
        $result = AssessmentResult::forTenant($this->alpha)->where('assessment_mode', 'online')->firstOrFail();
        $this->assertSame('9.25', $result->mark);
        $this->assertFalse(array_key_exists('score', $result->attempt->getAttributes()));
        $this->reject(fn () => $this->duplicate($result), 1062);
        $this->reject(fn () => $result->fresh()->update(['mark' => '-0.01']), 3819);
        $otherStudent = StudentProfile::forTenant($this->alpha)->where('id', '!=', $result->student_profile_id)->firstOrFail();
        $this->reject(fn () => $result->fresh()->update(['student_profile_id' => $otherStudent->id]), 1452);
        $this->reject(fn () => $result->attempt->replicate(['active_student_key'])->save(), 1062);
        $this->reject(fn () => DB::table('assessment_attempts')->where('id', $result->assessment_attempt_id)->update(['attempt_number' => 0]), 3819);
    }

    public function test_manual_results_cannot_masquerade_as_online_attempts(): void
    {
        $manual = Assessment::forTenant($this->alpha)->where('mode', 'manual')->firstOrFail();
        $result = $manual->results()->firstOrFail();
        $this->assertNull($result->assessment_attempt_id);
        $this->assertSame('18.75', $result->mark);
        $this->reject(fn () => AssessmentAttempt::factory()->forTenant($this->alpha)->create(['assessment_id' => $manual->id, 'student_profile_id' => $result->student_profile_id]), 1452);
        $this->reject(fn () => Question::factory()->forTenant($this->alpha)->create(['assessment_id' => $manual->id]), 1452);
        $this->reject(fn () => $result->fresh()->update(['assessment_attempt_id' => AssessmentAttempt::forTenant($this->alpha)->firstOrFail()->id]), [1452, 3819]);
        $this->reject(fn () => $result->fresh()->update(['graded_by_user_id' => null]), 3819);
    }

    public function test_many_group_membership_and_deduplicated_task_recipients_load_correctly(): void
    {
        $profile = StudentProfile::forTenant($this->alpha)->orderBy('id')->firstOrFail();
        $this->assertCount(2, $profile->groups);
        $this->assertCount(2, $profile->enrollments);
        $task = Task::forTenant($this->alpha)->with(['groups', 'assignments.submission'])->firstOrFail();
        $this->assertCount(2, $task->groups);
        $this->assertCount(2, $task->assignments);
        $this->reject(fn () => $this->duplicate($task->assignments->first()), 1062);
        $this->reject(fn () => $this->duplicate($task->assignments->first()->submission), 1062);
        $tenants = Tenant::with(['users', 'groups.assessments.questions.options', 'studentProfiles.enrollments'])->get();
        foreach ($tenants as $tenant) {
            foreach ($tenant->users as $user) {
                $this->assertSame($tenant->id, $user->tenant_id);
            }
        }
        $this->assertSame(3, User::forTenant($this->alpha)->count());
    }

    public function test_private_fields_hashes_archival_and_restrict_delete_behavior(): void
    {
        $owner = $this->alpha->owner;
        $this->assertNotSame(PlatformAdmin::firstOrFail()->password, $owner->password);
        $this->assertNotSame('unknown', $owner->password);
        $this->assertFalse(Hash::needsRehash($owner->password));
        $this->assertArrayNotHasKey('password', $owner->toArray());
        $this->assertArrayNotHasKey('is_correct', QuestionOption::firstOrFail()->toArray());
        $this->assertArrayNotHasKey('grading_notes', Question::firstOrFail()->toArray());
        $this->assertArrayNotHasKey('teacher_notes', StudentProfile::firstOrFail()->toArray());
        $this->assertArrayNotHasKey('answer_text', AttemptAnswer::firstOrFail()->toArray());
        $this->reject(fn () => DB::table('tenants')->where('id', $this->alpha->id)->delete(), 1451);
        $this->alpha->delete();
        $this->assertSame(2, AssessmentResult::forTenant($this->alpha->id)->count());
        $this->reject(fn () => Tenant::factory()->create(['slug' => 'sample-alpha']), 1062);
    }

    public function test_platform_records_are_separate_and_tenant_logs_cannot_borrow_actors(): void
    {
        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('platform_admins', 'tenant_id'));
        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('platform_contact_leads', 'tenant_id'));
        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('platform_activity_logs', 'tenant_id'));
        $lead = ContactLead::forTenant($this->alpha)->firstOrFail();
        $this->reject(fn () => DB::table('contact_leads')->where('id', $lead->id)->update(['tenant_id' => null]), 1048);
        $this->reject(fn () => ActivityLog::factory()->forTenant($this->alpha)->create(['actor_user_id' => $this->beta->owner->id, 'action' => 'sample.action']), 1452);
        $this->reject(fn () => PlatformActivityLog::factory()->create(['action' => 'manual.unknown']), 3819);
        $this->assertArrayNotHasKey('metadata', ActivityLog::firstOrFail()->toArray());
    }

    public function test_every_concrete_model_has_a_valid_factory(): void
    {
        foreach ([AssessmentGroup::class, StudentCard::class, AttendanceChange::class, GroupSchedule::class, Tenant::class, PlatformAdmin::class, User::class, StudentProfile::class, SchoolYear::class, Term::class, GradeLevel::class, Subject::class, Group::class, Enrollment::class, ClassSession::class, SessionRosterEntry::class, AttendanceRecord::class, Assessment::class, AssessmentRecipient::class, Question::class, QuestionOption::class, AssessmentAttempt::class, AttemptAnswer::class, AssessmentResult::class, Task::class, TaskGroup::class, TaskAssignment::class, TaskSubmission::class, ContactLead::class, ActivityLog::class, PlatformContactLead::class, PlatformActivityLog::class] as $model) {
            $this->assertNotNull($model::factory()->create()->getKey(), $model);
        }
    }

    public function test_sample_seed_refuses_to_overwrite_existing_accounts(): void
    {
        $this->expectException(\LogicException::class);
        $this->seed(SampleDataSeeder::class);
    }
}
