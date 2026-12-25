<?php

namespace Tests\Database;

use App\Actions\ManageEnrollments;
use App\Enums\AccountRole;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\FinanceEntry;
use App\Models\Group;
use App\Models\LearningResource;
use App\Models\PlatformAdmin;
use App\Models\SessionRosterEntry;
use App\Models\StudentProfile;
use App\Models\StudentReport;
use App\Models\Task;
use App\Models\Tenant;
use App\Models\User;
use App\Support\SalaryCalculator;
use App\Support\TenantContext;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TeacherTeamTest extends TestCase
{
    private Tenant $tenant;

    private User $owner;

    private User $first;

    private User $second;

    private StudentProfile $student;

    private StudentProfile $otherStudent;

    private Group $group;

    private Group $otherGroup;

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
        $this->tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
        $this->tenant->forceFill(['team_enabled' => true])->save();
        app(TenantContext::class)->set($this->tenant);
        $this->owner = $this->tenant->owner;
        $this->owner->forceFill(['password' => 'Owner-Test-Password-123!', 'must_change_password' => false])->save();
        $this->login($this->owner);
        $this->first = User::factory()->forTenant($this->tenant)->create(['role' => 'instructor', 'username' => 'assistant-one', 'mobile' => '+201011110001'])->refresh();
        $this->second = User::factory()->forTenant($this->tenant)->create(['role' => 'instructor', 'username' => 'assistant-two', 'mobile' => '+201011110002'])->refresh();
        $this->student = StudentProfile::factory()->forTenant($this->tenant)->create(['assigned_teacher_user_id' => $this->first->id, 'assigned_teacher_user_role' => 'instructor']);
        $this->otherStudent = StudentProfile::factory()->forTenant($this->tenant)->create(['assigned_teacher_user_id' => $this->second->id, 'assigned_teacher_user_role' => 'instructor']);
        $this->group = Group::factory()->forTenant($this->tenant)->create(['teacher_id' => $this->first->id]);
        $this->otherGroup = Group::factory()->forTenant($this->tenant)->create(['teacher_id' => $this->second->id]);
    }

    private function login(User $actor): void
    {
        $actor->forceFill(['must_change_password' => false])->save();
        $this->actingAs($actor, 'web')->withSession(['identity.web.version' => $actor->auth_version]);
    }

    public function test_inline_salary_settings_json_is_owner_only_and_revisioned(): void
    {
        $month = now('Africa/Cairo')->format('Y-m');
        $this->postJson('/sample-alpha/teachers/payroll/plan', ['teacher_id' => $this->first->id, 'month' => $month, 'basis' => 'monthly', 'rate' => '1200.00', 'expected_revision' => 0])->assertOk()->assertJson(['saved' => true]);
        $response = $this->getJson('/sample-alpha/teachers/payroll?teacher='.$this->first->id.'&month='.$month)->assertOk();
        $response->assertJsonPath('plan.rate', '1200.00')->assertJsonPath('plan.revision', 1);
        $this->assertSame(['month', 'plan'], array_keys($response->json()));
        $this->postJson('/sample-alpha/teachers/payroll/plan', ['teacher_id' => $this->first->id, 'month' => $month, 'basis' => 'monthly', 'rate' => '1300.00', 'expected_revision' => 0])->assertConflict();
        $this->login($this->first);
        $this->getJson('/sample-alpha/teachers/payroll?teacher='.$this->first->id)->assertForbidden();
    }

    public function test_owner_creates_independent_accounts_with_one_time_credentials_and_no_role_assignment(): void
    {
        $data = ['name_ar' => 'معلم تجريبي', 'username' => 'new-assistant', 'mobile' => '01012345678', 'confirmed' => true];
        $response = $this->postJson('/sample-alpha/teachers', $data)->assertOk()->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $secret = $response->json('credentials.0.password');
        $member = User::forTenant($this->tenant)->where('username', 'new-assistant')->firstOrFail();
        $this->assertSame(AccountRole::Instructor, $member->role);
        $this->assertTrue($member->must_change_password);
        $this->assertNotSame($secret, $member->password);
        $this->assertTrue(Hash::check($secret, $member->password));
        $this->get('/sample-alpha/teachers')->assertOk()->assertDontSee($secret);
        $this->postJson('/sample-alpha/teachers', [...$data, 'username' => 'different', 'role' => 'owner'])->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->postJson('/sample-alpha/teachers', $data)->assertUnprocessable();
        // Mobile is optional; the required username remains the sign-in identifier.
        $this->postJson('/sample-alpha/teachers', ['name_ar' => 'مساعد بلا هاتف', 'username' => 'no-phone-assistant', 'confirmed' => true])->assertOk();
        $this->assertNull(User::forTenant($this->tenant)->where('username', 'no-phone-assistant')->value('mobile'));
    }

    public function test_directories_dashboard_profiles_and_private_cards_only_show_assigned_students(): void
    {
        $this->login($this->first);
        $this->get('/sample-alpha/students')->assertOk()->assertInertia(fn (Assert $p) => $p->component('StudentManagement')->has('students.data', 1)->where('students.data.0.id', $this->student->id));
        $this->get('/sample-alpha/dashboard')->assertOk()->assertInertia(fn (Assert $p) => $p->component('InstructorDashboard')->where('counts.students', 1)->where('counts.groups', 1)->missing('workspace.owner')->missing('finance'));
        $this->get('/sample-alpha/'.$this->student->slug)->assertOk();
        $this->get('/sample-alpha/'.$this->student->slug.'/card')->assertOk();
        foreach (['', '/photo', '/card', '/account', '/grades', '/attendance', '/tasks'] as $suffix) {
            $this->get('/sample-alpha/'.$this->otherStudent->slug.$suffix)->assertNotFound();
        }
        $this->get('/sample-beta/students')->assertNotFound();
    }

    public function test_instructor_is_denied_finance_team_branding_contacts_and_shared_mutations(): void
    {
        $this->login($this->first);
        foreach (['finance', 'teachers', 'settings', 'portfolio/settings', 'contact', 'community'] as $path) {
            $this->get('/sample-alpha/'.$path)->assertForbidden();
        }
        $this->postJson('/sample-alpha/teachers/settings', ['enabled' => false, 'confirmed' => true])->assertForbidden();
        $this->postJson('/sample-alpha/academics/subjects', ['name_ar' => 'س', 'name_en' => 'No', 'code' => 'NO'])->assertForbidden();
        $this->postJson('/sample-alpha/finance/expense', [])->assertForbidden();
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_student_crud_bulk_and_password_operations_reject_other_instructors_students(): void
    {
        $this->login($this->first);
        $created = $this->postJson('/sample-alpha/students', ['name_ar' => 'طالب جديد', 'mobile' => '+201011110003', 'group_ids' => []])->assertCreated();
        $new = StudentProfile::forTenant($this->tenant)->whereHas('user', fn ($q) => $q->where('mobile', '+201011110003'))->firstOrFail();
        $this->assertSame($this->first->id, $new->assigned_teacher_user_id);
        $this->assertNotEmpty($created->json('credentials.0.password'));
        $this->postJson('/sample-alpha/students/'.$this->otherStudent->id.'/operation', ['action' => 'archive', 'confirmed' => true])->assertNotFound();
        $this->postJson('/sample-alpha/students/bulk', ['action' => 'archive', 'confirmed' => true, 'ids' => [$this->student->id, $this->otherStudent->id]])->assertNotFound();
        $this->assertFalse($this->student->fresh()->trashed());
        $this->postJson('/sample-alpha/students/'.$new->id.'/operation', ['action' => 'archive', 'confirmed' => true])->assertOk();
        $this->postJson('/sample-alpha/students/'.$new->id.'/operation', ['action' => 'restore', 'confirmed' => true])->assertOk();
    }

    public function test_groups_sessions_exams_tasks_and_exports_reject_other_instructor_records(): void
    {
        $exam = Assessment::factory()->forTenant($this->tenant)->create(['group_id' => $this->otherGroup->id, 'assigned_teacher_user_id' => $this->second->id, 'assigned_teacher_user_role' => 'instructor']);
        $task = Task::factory()->forTenant($this->tenant)->create(['assigned_teacher_user_id' => $this->second->id, 'assigned_teacher_user_role' => 'instructor']);
        $session = ClassSession::factory()->forTenant($this->tenant)->create(['group_id' => $this->otherGroup->id]);
        $this->login($this->first);
        foreach (['groups/'.$this->otherGroup->id, 'exams/'.$exam->id, 'exams/'.$exam->id.'/export', 'tasks/'.$task->id, 'attendance/'.$session->id] as $path) {
            $this->get('/sample-alpha/'.$path)->assertNotFound();
        }
        $this->postJson('/sample-alpha/groups/'.$this->otherGroup->id.'/archive', ['confirmed' => true])->assertNotFound();
        $this->postJson('/sample-alpha/tasks/'.$task->id.'/archive', ['confirmed' => true])->assertNotFound();
        foreach (['groups', 'sessions', 'exams', 'grades', 'tasks', 'attendance', 'resources'] as $path) {
            $this->get('/sample-alpha/'.$path)->assertOk();
        }
        $this->postJson('/sample-alpha/groups/'.$this->group->id.'/enrollments', ['action' => 'enroll', 'student_ids' => [$this->otherStudent->id]])->assertNotFound();
    }

    public function test_transfer_preserves_history_withdraws_membership_and_revokes_previous_teachers_access(): void
    {
        DB::transaction(fn () => app(ManageEnrollments::class)->set($this->group, $this->student, true));
        $count = $this->student->cards()->count();
        $this->postJson('/sample-alpha/teachers/assign', ['teacher_id' => $this->second->id, 'students' => [['id' => $this->student->id, 'expected_teacher_id' => $this->first->id]], 'confirmed' => true])->assertOk();
        $this->assertSame($this->second->id, $this->student->fresh()->assigned_teacher_user_id);
        $this->assertNotNull($this->student->enrollments()->first()->left_at);
        $this->assertSame($count, $this->student->cards()->count());
        $this->postJson('/sample-alpha/teachers/assign', ['teacher_id' => $this->first->id, 'students' => [['id' => $this->student->id, 'expected_teacher_id' => $this->first->id]], 'confirmed' => true])->assertConflict();
        $this->login($this->first);
        $this->get('/sample-alpha/'.$this->student->slug)->assertNotFound();
        $this->login($this->second);
        $this->get('/sample-alpha/'.$this->student->slug)->assertOk();
        $this->login($this->owner);
        $this->get('/sample-alpha/'.$this->student->slug)->assertOk();
    }

    public function test_reset_suspend_and_disabling_team_revoke_sessions_without_erasing_students(): void
    {
        $before = $this->first->auth_version;
        $reset = $this->postJson('/sample-alpha/teachers/'.$this->first->id.'/reset', ['expected_version' => $before, 'current_password' => 'Owner-Test-Password-123!', 'confirmed' => true])->assertOk();
        $this->assertTrue(Hash::check($reset->json('credentials.0.password'), $this->first->fresh()->password));
        $this->actingAs($this->first, 'web')->withSession(['identity.web.version' => $before]);
        $this->get('/sample-alpha/dashboard')->assertRedirect('/sample-alpha/login');
        $this->login($this->owner);
        $this->postJson('/sample-alpha/teachers/'.$this->first->id.'/suspend', ['expected_version' => $this->first->fresh()->auth_version, 'confirmed' => true])->assertOk();
        $this->assertSame('suspended', $this->first->fresh()->status->value);
        $this->postJson('/sample-alpha/teachers/settings', ['enabled' => false, 'confirmed' => true])->assertForbidden();
        $admin = PlatformAdmin::firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($admin, 'admin')->withSession(['identity.admin.version' => $admin->auth_version]);
        $this->postJson('/admin/tenants/'.$this->tenant->id.'/teachers/settings', ['enabled' => false, 'confirmed' => true])->assertOk();
        $this->login($this->second->fresh());
        $this->get('/sample-alpha/dashboard')->assertRedirect('/sample-alpha/login');
        $this->login($this->owner);
        $this->get('/sample-alpha/'.$this->student->slug)->assertOk();
    }

    public function test_instructor_can_publish_tasks_grade_assessments_and_confirm_attendance_for_own_students(): void
    {
        $this->login($this->first);
        $taskData = ['title_ar' => 'مراجعة', 'title_en' => 'Revision', 'description_ar' => 'مراجعة الدرس', 'description_en' => 'Review the lesson', 'priority' => 'normal', 'group_ids' => [], 'student_ids' => [$this->student->id]];
        $this->postJson('/sample-alpha/tasks', $taskData)->assertOk();
        $task = Task::forTenant($this->tenant)->latest('id')->firstOrFail();
        $this->postJson('/sample-alpha/tasks/'.$task->id.'/publish', ['confirmed' => true])->assertOk();
        $this->postJson('/sample-alpha/tasks', [...$taskData, 'student_ids' => [$this->otherStudent->id]])->assertNotFound();
        $this->assertSame($this->first->id, $task->assigned_teacher_user_id);
        $examData = ['title_ar' => 'اختبار', 'title_en' => 'Assessment', 'instructions_ar' => 'أجب', 'instructions_en' => 'Answer', 'mode' => 'manual', 'group_id' => $this->group->id, 'group_ids' => [], 'student_ids' => [$this->student->id], 'maximum_mark' => '20.00', 'allowed_attempts' => 1, 'questions' => []];
        $this->postJson('/sample-alpha/exams', $examData)->assertOk();
        $exam = Assessment::forTenant($this->tenant)->latest('id')->firstOrFail();
        $this->postJson('/sample-alpha/exams/'.$exam->id.'/publish', ['confirmed' => true])->assertOk();
        $this->postJson('/sample-alpha/exams/'.$exam->id.'/manual', ['student_id' => $this->student->id, 'mark' => '18.50', 'expected_revision' => $exam->fresh()->edit_revision, 'confirmed' => true])->assertOk();
        $this->assertSame('instructor', $exam->results()->firstOrFail()->graded_by_user_role);
        $this->get('/sample-alpha/exams/'.$exam->id.'/export')->assertOk();
        $this->postJson('/sample-alpha/exams', [...$examData, 'group_id' => $this->otherGroup->id])->assertNotFound();
        DB::transaction(fn () => app(ManageEnrollments::class)->set($this->group, $this->student, true));
        $session = ClassSession::factory()->forTenant($this->tenant)->create(['group_id' => $this->group->id, 'starts_at' => now()->subMinutes(5), 'ends_at' => now()->addHour()]);
        (new SessionRosterEntry)->forceFill(['tenant_id' => $this->tenant->id, 'class_session_id' => $session->id, 'student_profile_id' => $this->student->id])->save();
        $base = '/sample-alpha/attendance/'.$session->id;
        $this->postJson($base.'/open', ['confirmed' => true])->assertOk();
        $ticket = $this->postJson($base.'/lookup', ['student_id' => $this->student->id])->assertOk()->json('ticket');
        $this->postJson($base.'/confirm', ['ticket' => $ticket, 'status' => 'present', 'confirmed' => true, 'verified' => true])->assertOk();
        $record = AttendanceRecord::forTenant($this->tenant)->where('class_session_id', $session->id)->firstOrFail();
        $this->assertSame('instructor', $record->marked_by_user_role);
        $this->assertSame('instructor', $record->changes()->firstOrFail()->actor_user_role);
        $this->postJson($base.'/lookup', ['student_id' => $this->otherStudent->id])->assertUnprocessable();
    }

    public function test_library_files_are_private_to_the_teachers_students_and_owner(): void
    {
        Storage::fake('local');
        $this->login($this->first);
        $file = UploadedFile::fake()->createWithContent('lesson.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aV1cAAAAASUVORK5CYII='));
        $this->post('/sample-alpha/resources', ['title' => 'درس تجريبي', 'file' => $file])->assertRedirect();
        $resource = LearningResource::forTenant($this->tenant)->latest('id')->firstOrFail();
        $this->assertSame($this->first->id, $resource->audience_teacher_user_id);
        $url = '/sample-alpha/resources/'.$resource->id.'/download';
        $this->get($url)->assertOk();
        $this->login($this->second);
        $this->get($url)->assertNotFound();
        $this->login($this->otherStudent->user);
        $this->get($url)->assertNotFound();
        $this->login($this->student->user);
        $this->get($url)->assertOk();
        $this->login($this->owner);
        $this->get($url)->assertOk();
    }

    public function test_management_chooses_each_files_audience_and_teachers_see_only_their_own(): void
    {
        Storage::fake('local');
        $png = fn () => UploadedFile::fake()->createWithContent('lesson.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aV1cAAAAASUVORK5CYII='));
        $this->login($this->owner);
        $this->post('/sample-alpha/resources', ['title' => 'للمعلم الأول', 'file' => $png(), 'audience_teacher_user_id' => $this->first->id])->assertRedirect();
        $forFirst = LearningResource::forTenant($this->tenant)->latest('id')->firstOrFail();
        $this->post('/sample-alpha/resources', ['title' => 'طلاب الإدارة', 'file' => $png(), 'audience_teacher_user_id' => $this->owner->id])->assertRedirect();
        $forOwner = LearningResource::forTenant($this->tenant)->latest('id')->firstOrFail();
        $this->post('/sample-alpha/resources', ['title' => 'للجميع', 'file' => $png()])->assertRedirect();
        $forAll = LearningResource::forTenant($this->tenant)->latest('id')->firstOrFail();
        $this->assertNull($forAll->audience_teacher_user_id);
        $this->post('/sample-alpha/resources', ['title' => 'خطأ', 'file' => $png(), 'audience_teacher_user_id' => $this->student->user_id])->assertSessionHasErrors('audience_teacher_user_id');
        $this->assertSame(3, LearningResource::forTenant($this->tenant)->count());

        $this->get('/sample-alpha/resources?teacher='.$this->first->id)->assertInertia(fn (Assert $p) => $p->has('resources.data', 1)->where('resources.data.0.id', $forFirst->id)->where('resources.data.0.audience.type', 'teacher')->where('resources.data.0.audience.name.en', $this->first->name_en)->has('teachers')->where('selfId', $this->owner->id));
        $this->get('/sample-alpha/resources?teacher=all')->assertInertia(fn (Assert $p) => $p->has('resources.data', 1)->where('resources.data.0.audience.type', 'all'));

        $download = fn (LearningResource $row) => '/sample-alpha/resources/'.$row->id.'/download';
        $this->login($this->student->user);
        $this->get($download($forFirst))->assertOk();
        $this->get($download($forAll))->assertOk();
        $this->get($download($forOwner))->assertNotFound();
        $this->login($this->otherStudent->user);
        $this->get($download($forFirst))->assertNotFound();

        // An assistant sees, archives and deletes only files for their own students, never management's or another assistant's.
        $this->login($this->first);
        $this->get('/sample-alpha/resources')->assertInertia(fn (Assert $p) => $p->has('resources.data', 1)->where('teachers', [])->where('resources.data.0.audience.type', 'teacher'));
        $this->get($download($forAll))->assertNotFound();
        $this->delete('/sample-alpha/resources/'.$forAll->id, ['confirmed' => true])->assertNotFound();
        $this->login($this->second);
        $this->delete('/sample-alpha/resources/'.$forFirst->id, ['confirmed' => true])->assertNotFound();
        $this->login($this->first);
        $this->delete('/sample-alpha/resources/'.$forFirst->id, ['confirmed' => true])->assertRedirect();
        $this->assertNull(LearningResource::withTrashed()->find($forFirst->id));
    }

    public function test_teachers_share_files_with_one_group_or_chosen_students_under_management_supervision(): void
    {
        Storage::fake('local');
        $png = fn () => UploadedFile::fake()->createWithContent('lesson.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aV1cAAAAASUVORK5CYII='));
        $classmate = StudentProfile::factory()->forTenant($this->tenant)->create(['assigned_teacher_user_id' => $this->first->id, 'assigned_teacher_user_role' => 'instructor']);
        $this->postJson('/sample-alpha/groups/'.$this->group->id.'/enrollments', ['action' => 'enroll', 'student_ids' => [$this->student->id]])->assertOk();
        $download = fn (LearningResource $row) => '/sample-alpha/resources/'.$row->id.'/download';
        $latest = fn () => LearningResource::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->latest('id')->firstOrFail();

        $this->login($this->first);
        $this->post('/sample-alpha/resources', ['title' => 'للمجموعة', 'file' => $png(), 'audience_group_id' => $this->group->id])->assertRedirect();
        $forGroup = $latest();
        $this->post('/sample-alpha/resources', ['title' => 'لطالب', 'file' => $png(), 'student_ids' => [$classmate->id]])->assertRedirect();
        $forOne = $latest();
        // An assistant cannot reach another teacher's group or students, nor mix a group with students.
        $this->post('/sample-alpha/resources', ['title' => 'x', 'file' => $png(), 'audience_group_id' => $this->otherGroup->id])->assertSessionHasErrors('audience_group_id');
        $this->post('/sample-alpha/resources', ['title' => 'x', 'file' => $png(), 'student_ids' => [$this->otherStudent->id]])->assertSessionHasErrors('student_ids');
        $this->post('/sample-alpha/resources', ['title' => 'x', 'file' => $png(), 'audience_group_id' => $this->group->id, 'student_ids' => [$classmate->id]])->assertSessionHasErrors('student_ids');
        $this->assertSame($this->first->id, $forGroup->audience_teacher_user_id);
        $this->get('/sample-alpha/resources')->assertInertia(fn (Assert $p) => $p->has('resources.data', 2)->where('resources.data.0.audience.type', 'students')->where('resources.data.0.audience.count', 1)->where('resources.data.1.audience.type', 'group')->has('shareGroups', 1)->has('shareStudents', 2));

        $this->login($this->student->user);
        $this->get($download($forGroup))->assertOk();
        $this->get($download($forOne))->assertNotFound();
        $this->login($classmate->user);
        $this->get($download($forOne))->assertOk();
        $this->get($download($forGroup))->assertNotFound();
        $this->login($this->otherStudent->user);
        $this->get($download($forGroup))->assertNotFound();
        $this->login($this->second);
        $this->get($download($forGroup))->assertNotFound();

        // Leaving the group removes access; management supervises everything.
        $this->login($this->owner);
        $this->postJson('/sample-alpha/groups/'.$this->group->id.'/enrollments', ['action' => 'remove', 'student_ids' => [$this->student->id]])->assertOk();
        $this->get($download($forGroup))->assertOk();
        $this->get($download($forOne))->assertOk();
        $this->post('/sample-alpha/resources', ['title' => 'من الإدارة', 'file' => $png(), 'audience_group_id' => $this->otherGroup->id])->assertRedirect();
        $this->assertSame($this->second->id, $latest()->audience_teacher_user_id);
        $this->login($this->student->user);
        $this->get($download($forGroup))->assertNotFound();

        // Permanent delete also removes the recipient rows.
        $this->login($this->first);
        $this->delete('/sample-alpha/resources/'.$forOne->id, ['confirmed' => true])->assertRedirect();
        $this->assertSame(0, DB::table('learning_resource_students')->where('learning_resource_id', $forOne->id)->count());
    }

    public function test_instructor_can_review_written_online_answers_without_access_to_another_teachers_attempt(): void
    {
        $this->login($this->first);
        $data = ['title_ar' => 'اختبار كتابي', 'title_en' => 'Written exam', 'instructions_ar' => 'أجب', 'instructions_en' => 'Answer', 'mode' => 'online', 'group_id' => $this->group->id, 'group_ids' => [], 'student_ids' => [$this->student->id], 'maximum_mark' => '20.00', 'allowed_attempts' => 1, 'duration_minutes' => 30, 'opens_at' => now()->subMinutes(5)->toISOString(), 'closes_at' => now()->addHour()->toISOString(), 'questions' => [['type' => 'short_answer', 'prompt_ar' => 'اشرح', 'prompt_en' => 'Explain', 'maximum_mark' => '20.00', 'options' => []]]];
        $id = $this->postJson('/sample-alpha/exams', $data)->assertOk()->json('id');
        $this->postJson('/sample-alpha/exams/'.$id.'/publish', ['confirmed' => true])->assertOk();
        $exam = Assessment::forTenant($this->tenant)->findOrFail($id);
        $question = $exam->questions()->firstOrFail();
        $this->login($this->student->user);
        $attemptId = $this->postJson('/sample-alpha/exams/'.$id.'/start', ['confirmed' => true])->assertOk()->json('id');
        $attempt = AssessmentAttempt::forTenant($this->tenant)->findOrFail($attemptId);
        $this->postJson('/sample-alpha/exams/'.$id.'/attempts/'.$attemptId.'/submit', ['expected_revision' => $attempt->save_revision, 'confirmed' => true, 'answers' => [['question_id' => $question->id, 'answer_text' => 'إجابة تجريبية']]])->assertOk();
        $this->login($this->first);
        $attempt = $attempt->fresh();
        $this->get('/sample-alpha/exams/'.$id.'/attempts/'.$attemptId)->assertOk();
        $this->postJson('/sample-alpha/exams/'.$id.'/attempts/'.$attemptId.'/grade', ['expected_revision' => $attempt->save_revision, 'confirmed' => true, 'grades' => [['question_id' => $question->id, 'mark' => '19.25']]])->assertOk();
        $this->assertSame('19.25', $exam->results()->firstOrFail()->mark);
        $this->login($this->second);
        $this->get('/sample-alpha/exams/'.$id.'/attempts/'.$attemptId)->assertNotFound();
        $this->login($this->owner);
        $this->postJson('/sample-alpha/teachers/assign', ['teacher_id' => $this->second->id, 'students' => [['id' => $this->student->id, 'expected_teacher_id' => $this->first->id]], 'confirmed' => true])->assertOk();
        $this->login($this->first);
        $this->postJson('/sample-alpha/exams/'.$id.'/release', ['confirmed' => true])->assertNotFound();
    }

    public function test_team_accounts_can_be_archived_restored_and_cannot_target_another_workspace(): void
    {
        $version = $this->first->auth_version;
        $this->postJson('/sample-alpha/teachers/'.$this->first->id.'/archive', ['expected_version' => $version, 'confirmed' => true])->assertOk();
        $member = User::withTrashed()->findOrFail($this->first->id);
        $this->assertTrue($member->trashed());
        $this->postJson('/sample-alpha/teachers/'.$member->id.'/restore', ['expected_version' => $member->auth_version, 'confirmed' => true])->assertOk();
        $this->assertFalse($member->fresh()->trashed());
        $other = Tenant::whereSlug('sample-beta')->firstOrFail();
        $this->postJson('/sample-alpha/teachers/assign', ['teacher_id' => $other->owner->id, 'students' => [['id' => $this->student->id, 'expected_teacher_id' => $this->first->id]], 'confirmed' => true])->assertNotFound();
        $this->postJson('/sample-alpha/teachers/'.$other->owner->id.'/reset', ['expected_version' => $other->owner->auth_version, 'current_password' => 'Owner-Test-Password-123!', 'confirmed' => true])->assertNotFound();
        $this->assertSame($this->first->id, $this->student->fresh()->assigned_teacher_user_id);
    }

    public function test_platform_admin_manages_an_explicit_team_without_web_impersonation(): void
    {
        $admin = PlatformAdmin::firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($admin, 'admin')->withSession(['identity.admin.version' => $admin->auth_version]);
        $url = '/admin/tenants/'.$this->tenant->id.'/teachers';
        $this->get($url)->assertOk()->assertInertia(fn (Assert $p) => $p->component('TeacherTeam')->where('base', '/admin/tenants/'.$this->tenant->id)->where('management.admin', true));
        $this->postJson($url, ['name_ar' => 'مساعد تجريبي', 'username' => 'admin-created-instructor', 'mobile' => '+201011110099', 'confirmed' => true])->assertOk();
        $this->assertAuthenticatedAs($this->owner, 'web');
        $this->assertSame(AccountRole::Instructor, User::forTenant($this->tenant)->where('username', 'admin-created-instructor')->firstOrFail()->role);
    }

    public function test_management_students_join_instructor_groups_in_one_step_without_taking_students_from_instructors(): void
    {
        $managed = StudentProfile::factory()->forTenant($this->tenant)->create(['assigned_teacher_user_id' => $this->owner->id, 'assigned_teacher_user_role' => 'owner']);
        $ownerGroup = Group::factory()->forTenant($this->tenant)->create(['teacher_id' => $this->owner->id]);
        // Management student + management group: allowed as is.
        $this->postJson('/sample-alpha/groups/'.$ownerGroup->id.'/enrollments', ['action' => 'enroll', 'student_ids' => [$managed->id]])->assertOk();
        // Still enrolled under the owner, so joining an instructor's group needs an explicit Team transfer.
        $this->postJson('/sample-alpha/groups/'.$this->group->id.'/enrollments', ['action' => 'enroll', 'student_ids' => [$managed->id]])->assertUnprocessable()->assertJsonValidationErrors('group_ids');
        $this->postJson('/sample-alpha/groups/'.$ownerGroup->id.'/enrollments', ['action' => 'remove', 'student_ids' => [$managed->id]])->assertOk();
        // No other current enrollment: the student moves to the instructor in the same step.
        $this->postJson('/sample-alpha/groups/'.$this->group->id.'/enrollments', ['action' => 'enroll', 'student_ids' => [$managed->id]])->assertOk();
        $this->assertSame($this->first->id, $managed->fresh()->assigned_teacher_user_id);
        $this->assertSame('instructor', $managed->fresh()->assigned_teacher_user_role);
        // An instructor's student is never silently moved to another teacher's group.
        $this->postJson('/sample-alpha/groups/'.$this->otherGroup->id.'/enrollments', ['action' => 'enroll', 'student_ids' => [$managed->id]])->assertUnprocessable()->assertJsonValidationErrors('group_ids');
        $this->assertSame($this->first->id, $managed->fresh()->assigned_teacher_user_id);
    }

    public function test_shared_classroom_conflicts_are_checked_without_exposing_another_teachers_sessions(): void
    {
        $this->travelTo(Carbon::parse('2026-12-04 12:00:00', 'UTC'));
        $this->beforeApplicationDestroyed(fn () => $this->travelBack());
        ClassSession::factory()->forTenant($this->tenant)->create(['group_id' => $this->otherGroup->id, 'starts_at' => '2027-01-07 08:00:00', 'ends_at' => '2027-01-07 09:00:00', 'location' => 'Shared room']);
        $this->login($this->first);
        $data = ['group_id' => $this->group->id, 'title_ar' => 'حصة تجريبية', 'title_en' => 'Sample lesson', 'date' => '2027-01-07', 'local_start' => '10:00', 'local_end' => '11:00', 'status' => 'scheduled', 'location' => 'Shared room', 'meeting_url' => 'https://meet.google.com/abc-defg-hij'];
        // Adding lessons is management-only: the instructor cannot create them, even for an own group.
        $this->postJson('/sample-alpha/sessions', [...$data, 'location' => 'Separate room'])->assertForbidden();
        $this->get('/sample-alpha/sessions?month=2027-01')->assertOk()->assertInertia(fn (Assert $p) => $p->where('canSchedule', false)->has('records.data', 0));
        $this->get('/sample-alpha/groups/'.$this->group->id)->assertOk()->assertInertia(fn (Assert $p) => $p->where('canSchedule', false));
        $rule = ['weekday' => 4, 'local_start' => '12:00', 'local_end' => '13:00', 'effective_from' => '2027-01-07', 'effective_until' => '2027-01-07', 'topic_ar' => 'مراجعة', 'meeting_url' => 'https://meet.google.com/abc-defg-hij'];
        $this->postJson('/sample-alpha/groups/'.$this->group->id.'/schedules', $rule)->assertForbidden();
        $this->login($this->owner);
        $this->get('/sample-alpha/sessions?month=2027-01')->assertOk()->assertInertia(fn (Assert $p) => $p->where('canSchedule', true));
        $this->postJson('/sample-alpha/sessions', $data)->assertUnprocessable()->assertJsonValidationErrors('local_start');
        $this->postJson('/sample-alpha/sessions', [...$data, 'location' => 'Separate room'])->assertOk();
        $this->login($this->first);
        $this->get('/sample-alpha/sessions?month=2027-01')->assertOk()->assertInertia(fn (Assert $p) => $p->has('records.data', 1));
    }

    public function test_owner_can_edit_historical_group_details_without_reactivating_its_suspended_teacher(): void
    {
        $this->postJson('/sample-alpha/teachers/'.$this->first->id.'/suspend', ['expected_version' => $this->first->auth_version, 'confirmed' => true])->assertOk();
        $group = $this->group;
        $data = ['name_ar' => 'مجموعة محدّثة', 'name_en' => 'Updated group', 'school_year_id' => $group->school_year_id, 'term_id' => $group->term_id, 'grade_level_id' => $group->grade_level_id, 'subject_id' => $group->subject_id, 'teacher_id' => $this->first->id];
        $this->patchJson('/sample-alpha/groups/'.$group->id, $data)->assertOk();
        $this->postJson('/sample-alpha/groups', $data)->assertUnprocessable()->assertJsonValidationErrors('teacher_id');
        $this->assertSame('suspended', $this->first->fresh()->status->value);
    }

    public function test_private_reports_follow_student_responsibility_and_never_expose_guardian_contacts_to_students(): void
    {
        Storage::fake('local');
        $this->student->forceFill(['guardian_name' => 'Fictional parent', 'guardian_mobile' => '+201011112222'])->save();
        $this->login($this->first);
        $data = ['student_profile_id' => $this->student->id, 'title' => 'Monthly progress', 'reported_on' => '2026-12-01', 'file' => UploadedFile::fake()->create('progress.pdf', 12, 'application/pdf')];
        $this->post('/sample-alpha/resources/reports', $data)->assertRedirect();
        $report = StudentReport::forTenant($this->tenant)->firstOrFail();
        $url = '/sample-alpha/resources/reports/'.$report->id.'/download';
        $this->get('/sample-alpha/resources/reports')->assertOk()->assertInertia(fn (Assert $p) => $p->has('records.data', 1)->where('records.data.0.guardian.name', 'Fictional parent'));
        $this->get($url)->assertOk();
        $this->post('/sample-alpha/resources/reports', [...$data, 'student_profile_id' => $this->otherStudent->id])->assertNotFound();
        $this->login($this->second);
        $this->get($url)->assertNotFound();
        $this->login($this->student->user);
        $this->get($url)->assertOk();
        $this->get('/sample-alpha/resources/reports')->assertOk()->assertInertia(fn (Assert $p) => $p->has('records.data', 1)->where('records.data.0.guardian', null)->where('canManage', false));
        $this->post('/sample-alpha/resources/reports', $data)->assertForbidden();
        $this->login($this->otherStudent->user);
        $this->get($url)->assertNotFound();
        $this->login($this->owner);
        $this->post('/sample-alpha/resources/reports/'.$report->id.'/archive', ['confirmed' => true, 'restore' => false])->assertRedirect();
        $this->login($this->student->user);
        $this->get($url)->assertNotFound();
        $this->login($this->owner);
        $this->post('/sample-alpha/resources/reports/'.$report->id.'/archive', ['confirmed' => true, 'restore' => true])->assertRedirect();
        $this->get($url)->assertOk();
        $this->get('/sample-beta/resources/reports/'.$report->id.'/download')->assertNotFound();
    }

    public function test_salary_is_private_idempotent_and_posts_one_real_expense(): void
    {
        $month = now()->subMonth()->format('Y-m');
        $base = '/sample-alpha/teachers/payroll';
        $this->post($base.'/plan', ['teacher_id' => $this->first->id, 'month' => $month, 'basis' => 'monthly', 'rate' => '1234.56', 'expected_revision' => 0])->assertRedirect();
        $quote = app(SalaryCalculator::class)->quote($this->tenant, $this->first, $month);
        $this->assertSame('1234.56', $quote['amount']);
        $this->login($this->first);
        $this->get($base.'?month='.$month.'&teacher='.$this->second->id)->assertOk()->assertInertia(fn (Assert $p) => $p->where('teacher.id', $this->first->id)->where('quote.amount', '1234.56')->where('canManage', false)->has('teachers.data', 1));
        $this->get('/sample-alpha/finance')->assertForbidden();
        $this->post($base.'/plan', ['teacher_id' => $this->first->id, 'month' => $month, 'basis' => 'monthly', 'rate' => '1', 'expected_revision' => 1])->assertForbidden();
        $this->login($this->owner);
        $data = ['teacher_id' => $this->first->id, 'month' => $month, 'quote' => $quote['quote'], 'request_key' => (string) Str::uuid(), 'confirmed' => true];
        $this->post($base.'/pay', [...$data, 'quote' => str_repeat('0', 64)])->assertStatus(409);
        $this->post($base.'/pay', $data)->assertRedirect();
        $this->post($base.'/pay', $data)->assertRedirect();
        $this->assertSame(1, DB::table('instructor_salary_statements')->where('tenant_id', $this->tenant->id)->count());
        $this->assertSame('1234.56', DB::table('finance_entries')->where('tenant_id', $this->tenant->id)->where('category', 'salaries')->sum('amount'));
        $this->post($base.'/plan', ['teacher_id' => $this->first->id, 'month' => $month, 'basis' => 'monthly', 'rate' => '1', 'expected_revision' => 1])->assertUnprocessable();
        $this->login($this->student->user);
        $this->get($base)->assertForbidden();
    }

    public function test_salary_session_and_percentage_use_completed_and_actual_unclaimed_sources(): void
    {
        $month = now()->subMonth()->format('Y-m');
        $day = $month.'-10';
        $base = '/sample-alpha/teachers/payroll';
        foreach (['completed', 'cancelled', 'scheduled'] as $i => $status) {
            ClassSession::factory()->forTenant($this->tenant)->create(['group_id' => $this->group->id, 'teacher_id' => $this->first->id, 'status' => $status, 'starts_at' => $day.' 10:00:00', 'ends_at' => $day.' 11:00:00']);
        }
        $this->post($base.'/plan', ['teacher_id' => $this->first->id, 'month' => $month, 'basis' => 'session', 'rate' => '75.25', 'expected_revision' => 0])->assertRedirect();
        $quote = app(SalaryCalculator::class)->quote($this->tenant, $this->first, $month);
        $this->assertSame(1, $quote['units']);
        $this->assertSame('75.25', $quote['amount']);
        $this->post($base.'/plan', ['teacher_id' => $this->first->id, 'month' => $month, 'basis' => 'percentage', 'rate' => '12.5', 'expected_revision' => 1])->assertRedirect();
        $entry = (new FinanceEntry)->forceFill(['tenant_id' => $this->tenant->id, 'student_profile_id' => $this->student->id, 'kind' => 'receipt', 'amount' => '101.01', 'paid_on' => $day, 'category' => 'student_fee', 'request_key' => (string) Str::uuid(), 'request_hash' => str_repeat('a', 64), 'created_by_user_id' => $this->owner->id]);
        $entry->save();
        $quote = app(SalaryCalculator::class)->quote($this->tenant, $this->first, $month);
        $this->assertSame('101.01', $quote['basis_amount']);
        $this->assertSame('12.63', $quote['amount']);
        $this->post($base.'/pay', ['teacher_id' => $this->first->id, 'month' => $month, 'quote' => $quote['quote'], 'confirmed' => true, 'request_key' => (string) Str::uuid()])->assertRedirect();
        $this->student->forceFill(['assigned_teacher_user_id' => $this->second->id])->save();
        $this->post($base.'/plan', ['teacher_id' => $this->second->id, 'month' => $month, 'basis' => 'percentage', 'rate' => '50', 'expected_revision' => 0])->assertRedirect();
        $second = app(SalaryCalculator::class)->quote($this->tenant, $this->second, $month);
        $this->assertSame('0.00', $second['amount']);
    }
}
