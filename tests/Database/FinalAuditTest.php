<?php

namespace Tests\Database;

use App\Actions\ManageAssessments;
use App\Actions\ManageStudent;
use App\Actions\ManageWorkspace;
use App\Models\ActivityLog;
use App\Models\Assessment;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\PlatformAdmin;
use App\Models\SessionRosterEntry;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Support\StaffDashboardData;
use App\Support\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FinalAuditTest extends TestCase
{
    private Tenant $tenant;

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
        $this->tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
        app(TenantContext::class)->set($this->tenant);
    }

    public function test_teacher_summary_is_scoped_bounded_and_does_not_expose_log_metadata(): void
    {
        $owner = $this->tenant->owner;
        $owner->forceFill(['must_change_password' => false])->save();
        $beta = Tenant::whereSlug('sample-beta')->firstOrFail();
        $foreign = ActivityLog::factory()->forTenant($beta)->create(['actor_user_id' => $beta->owner->id, 'action' => 'student.created', 'occurred_at' => now()->addMinute()]);
        ActivityLog::factory()->forTenant($this->tenant)->create(['actor_user_id' => $owner->id, 'action' => 'student.updated', 'occurred_at' => now(), 'metadata' => ['private' => 'must never reach the feed']]);
        $this->actingAs($owner, 'web')->withSession(['identity.web.version' => $owner->auth_version]);
        $this->get('/sample-alpha/dashboard')->assertOk()->assertInertia(fn (Assert $p) => $p->has('summary.attendance')
            ->where('summary.activity', fn ($events) => count($events) <= 8 && ! collect($events)->contains('id', 'tenant-'.$foreign->id))
            ->missing('summary.activity.0.metadata')->missing('summary.activity.0.actor_user_id')->missing('summary.activity.0.action'));
        $this->get('/sample-beta/dashboard')->assertNotFound();
        $student = $this->tenant->studentProfiles()->firstOrFail()->user;
        $student->forceFill(['must_change_password' => false])->save();
        $this->actingAs($student, 'web')->withSession(['identity.web.version' => $student->auth_version]);
        $this->get('/sample-alpha/dashboard')->assertRedirect('/sample-alpha/'.$student->studentProfile->slug);
    }

    public function test_attendance_summary_excludes_unmarked_excused_future_and_old_lessons(): void
    {
        ClassSession::forTenant($this->tenant)->update(['starts_at' => now()->subDays(40), 'ends_at' => now()->subDays(40)->addHour()]);
        $student = $this->tenant->studentProfiles()->firstOrFail();
        $group = $this->tenant->groups()->firstOrFail();
        foreach (['present', 'late', 'absent', 'excused'] as $status) {
            $lesson = ClassSession::factory()->forTenant($this->tenant)->create(['group_id' => $group->id, 'starts_at' => now()->subDay(), 'ends_at' => now()->subDay()->addHour()]);
            SessionRosterEntry::factory()->forTenant($this->tenant)->create(['class_session_id' => $lesson->id, 'student_profile_id' => $student->id]);
            AttendanceRecord::factory()->forTenant($this->tenant)->create(['class_session_id' => $lesson->id, 'student_profile_id' => $student->id, 'status' => $status]);
        }
        for ($n = 1; $n <= 7; $n++) {
            ClassSession::factory()->forTenant($this->tenant)->create(['group_id' => $group->id, 'starts_at' => now()->addDays($n), 'ends_at' => now()->addDays($n)->addHour()]);
        }
        $summary = app(StaffDashboardData::class)->workspace($this->tenant, '/sample-alpha');
        $this->assertSame('66.67', $summary['attendance']['rate']);
        $this->assertSame(3, $summary['attendance']['marked']);
        $this->assertCount(5, $summary['lessons']);
        $this->assertLessThanOrEqual(5, count($summary['grades']));
    }

    public function test_admin_activity_merges_bounded_global_and_explicit_tenant_events(): void
    {
        $admin = PlatformAdmin::firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        ActivityLog::factory()->forTenant($this->tenant)->create(['actor_admin_id' => $admin->id, 'action' => 'student.created', 'occurred_at' => now()]);
        $this->actingAs($admin, 'admin')->withSession(['identity.admin.version' => $admin->auth_version]);
        $this->get('/admin')->assertOk()->assertInertia(fn (Assert $p) => $p->where('summary.attendance', null)
            ->where('summary.activity', fn ($events) => count($events) <= 8 && collect($events)->contains('category', 'student'))->missing('summary.activity.0.metadata'));
        $plan = DB::select('EXPLAIN SELECT id FROM activity_logs ORDER BY occurred_at DESC, id DESC LIMIT 8');
        $this->assertSame('activity_platform_recent_ix', $plan[0]->key);
    }

    public function test_stale_suspended_admin_cannot_change_workspace_lifecycle(): void
    {
        $admin = PlatformAdmin::firstOrFail();
        PlatformAdmin::whereKey($admin->id)->update(['status' => 'suspended']);
        try {
            app(ManageWorkspace::class)->lifecycle($admin, $this->tenant, 'suspend');
            $this->fail('Stale administrator was authorized.');
        } catch (AuthorizationException) {
            $this->assertSame('active', $this->tenant->fresh()->status->value);
        }
    }

    public function test_stale_suspended_owner_cannot_edit_public_workspace_content(): void
    {
        $owner = $this->tenant->owner;
        $owner->newQuery()->whereKey($owner->id)->update(['status' => 'suspended']);
        $name = $this->tenant->name_en;
        try {
            app(ManageWorkspace::class)->save($owner, ['name_en' => 'Unauthorized change', 'published' => true], $this->tenant);
            $this->fail('Stale owner was authorized.');
        } catch (AuthorizationException) {
            $this->assertSame($name, $this->tenant->fresh()->name_en);
        }
    }

    public function test_reset_reauthentication_checks_the_current_operator_hash(): void
    {
        $owner = $this->tenant->owner;
        $owner->forceFill(['password' => 'Previous-Operator-Password-7!'])->save();
        $owner->newQuery()->whereKey($owner->id)->update(['password' => Hash::make('Replacement-Operator-Password-8!')]);
        $student = $this->tenant->studentProfiles()->firstOrFail();
        $hash = $student->user->password;
        try {
            app(ManageStudent::class)->operate($owner, $this->tenant, [$student->id], ['action' => 'reset', 'current_password' => 'Previous-Operator-Password-7!']);
            $this->fail('A stale password authorized reset.');
        } catch (ValidationException) {
            $this->assertSame($hash, $student->user->fresh()->password);
        }
    }

    public function test_assessment_publication_does_not_query_once_per_recipient(): void
    {
        $owner = $this->tenant->owner;
        $students = StudentProfile::factory()->forTenant($this->tenant)->count(25)->create();
        $counts = [];
        foreach ([2, 25] as $size) {
            $exam = Assessment::factory()->forTenant($this->tenant)->manual()->create(['group_id' => $this->tenant->groups()->firstOrFail()->id]);
            $rows = $students->take($size)->map(fn ($s) => ['tenant_id' => $this->tenant->id, 'assessment_id' => $exam->id, 'student_profile_id' => $s->id, 'assigned_at' => now(), 'created_at' => now(), 'updated_at' => now()])->all();
            DB::table('assessment_recipients')->insert($rows);
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(ManageAssessments::class)->run($owner, $this->tenant, 'publish', [], $exam);
            $counts[] = count(DB::getQueryLog());
            DB::disableQueryLog();
        }
        $this->assertLessThanOrEqual($counts[0] + 1, $counts[1]);
    }

    public function test_mutation_rate_limits_do_not_starve_unrelated_imports(): void
    {
        $owner = $this->tenant->owner;
        $owner->forceFill(['must_change_password' => false])->save();
        $this->actingAs($owner, 'web')->withSession(['identity.web.version' => $owner->auth_version]);
        $student = $this->tenant->studentProfiles()->firstOrFail();
        $operation = '/sample-alpha/students/'.$student->id.'/operation';
        $payload = ['action' => 'reset', 'confirmed' => true, 'current_password' => 'An-Incorrect-Operator-Password-9!'];
        for ($i = 0; $i < 10; $i++) {
            $this->postJson($operation, $payload)->assertUnprocessable();
        }
        $this->postJson($operation, $payload)->assertStatus(429);
        $file = UploadedFile::fake()->createWithContent('bounded.csv', "name_ar,mobile\nFictional import,+999888777666\n");
        $this->post('/sample-alpha/students/import/preview', ['file' => $file], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('valid', true);
    }
}
