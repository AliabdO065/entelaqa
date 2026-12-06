<?php

namespace Tests\Database;

use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\PlatformAdmin;
use App\Models\SessionRosterEntry;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class QrAttendanceTest extends TestCase
{
    private Tenant $tenant;

    private Tenant $other;

    private User $owner;

    private StudentProfile $student;

    private ClassSession $lesson;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_MYSQL_SCHEMA_TESTS') !== '1') {
            $this->markTestSkipped('Requires an owned disposable MySQL database.');
        }
        $this->assertMatchesRegularExpression('/^othtas_schema_test_[a-z0-9_]+$/', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        $this->travelTo(Carbon::parse('2026-11-07 14:10:00', 'UTC'));
        $this->beforeApplicationDestroyed(fn () => $this->travelBack());
        $this->tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
        $this->other = Tenant::whereSlug('sample-beta')->firstOrFail();
        $this->owner = $this->tenant->owner;
        $this->owner->forceFill(['must_change_password' => false])->save();
        $this->student = $this->tenant->studentProfiles()->orderBy('id')->firstOrFail();
        $group = $this->tenant->groups()->orderBy('id')->firstOrFail();
        $this->lesson = ClassSession::factory()->forTenant($this->tenant)->create(['group_id' => $group->id, 'starts_at' => '2026-11-07 14:00:00', 'ends_at' => '2026-11-07 15:30:00']);
        SessionRosterEntry::factory()->forTenant($this->tenant)->create(['class_session_id' => $this->lesson->id, 'student_profile_id' => $this->student->id]);
        config(['app.url' => 'https://example.test']);
        $this->teacher();
    }

    private function teacher(): void
    {
        $this->actingAs($this->owner, 'web')->withSession(['identity.web.version' => $this->owner->auth_version]);
    }

    private function url(): string
    {
        return '/sample-alpha/attendance/'.$this->lesson->id;
    }

    private function card(): string
    {
        return $this->student->cards()->whereNull('revoked_at')->firstOrFail()->identifier;
    }

    private function open(): void
    {
        $this->postJson($this->url().'/open', ['confirmed' => true])->assertOk();
    }

    private function preview(): string
    {
        return $this->postJson($this->url().'/lookup', ['payload' => 'https://example.test/sample-alpha/qr/'.$this->card()])->assertOk()->json('ticket');
    }

    private function mark(string $ticket, string $status = 'present')
    {
        return $this->postJson($this->url().'/confirm', ['ticket' => $ticket, 'status' => $status, 'confirmed' => true, 'verified' => true]);
    }

    public function test_cards_are_opaque_and_private_and_get_never_records_attendance(): void
    {
        $identifier = $this->card();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $identifier);
        $before = AttendanceRecord::count();
        $this->get('/sample-alpha/qr/'.$identifier)->assertRedirect('/sample-alpha/'.$this->student->slug);
        $this->get('/sample-alpha/'.$this->student->slug.'/card')->assertOk()->assertInertia(fn (Assert $p) => $p->where('cards.0.identifier', $identifier)->missing('cards.0.password')->missing('cards.0.mobile'));
        $this->assertSame($before, AttendanceRecord::count());
        $this->app['auth']->guard('web')->logout();
        $this->get('/sample-alpha/qr/'.$identifier)->assertRedirect('/sample-alpha/login')->assertDontSee($this->student->user->name_en);
        $this->get('/sample-alpha/'.$this->student->slug.'/card')->assertRedirect('/sample-alpha/login');
    }

    public function test_lookup_requires_open_window_then_identity_verification_and_explicit_confirmation(): void
    {
        $this->postJson($this->url().'/lookup', ['payload' => $this->card()])->assertUnprocessable();
        $this->open();
        $ticket = $this->preview();
        $this->assertSame(0, AttendanceRecord::forTenant($this->tenant)->where('class_session_id', $this->lesson->id)->count());
        $this->postJson($this->url().'/confirm', ['ticket' => $ticket, 'status' => 'present', 'confirmed' => true])->assertUnprocessable();
        $this->postJson($this->url().'/confirm', ['ticket' => $ticket, 'status' => 'present', 'verified' => true])->assertUnprocessable();
        $this->mark($ticket)->assertOk()->assertJsonPath('already_recorded', false);
        $record = AttendanceRecord::forTenant($this->tenant)->where('class_session_id', $this->lesson->id)->firstOrFail();
        $this->assertSame('qr', $record->source);
        $this->assertSame('present', $record->status->value);
        $this->assertSame($this->owner->id, $record->marked_by_user_id);
        $this->assertSame(1, $record->changes()->count());
    }

    public function test_duplicate_scans_are_idempotent_and_cannot_overwrite_status(): void
    {
        $this->open();
        $ticket = $this->preview();
        $this->mark($ticket)->assertOk();
        $this->mark($ticket)->assertOk()->assertJsonPath('already_recorded', true);
        $this->mark($this->preview())->assertOk()->assertJsonPath('already_recorded', true);
        $this->mark($ticket, 'late')->assertUnprocessable();
        $records = AttendanceRecord::forTenant($this->tenant)->where('class_session_id', $this->lesson->id)->get();
        $this->assertCount(1, $records);
        $this->assertSame(1, $records[0]->revision);
        $this->assertSame(1, $records[0]->changes()->count());
    }

    public function test_cross_tenant_cards_sessions_records_and_external_urls_are_rejected(): void
    {
        $this->open();
        $foreign = $this->other->studentProfiles()->firstOrFail()->cards()->whereNull('revoked_at')->firstOrFail();
        foreach ([$foreign->identifier, 'https://example.test/sample-beta/qr/'.$foreign->identifier, 'https://evil.example/sample-alpha/qr/'.$this->card()] as $payload) {
            $this->postJson($this->url().'/lookup', ['payload' => $payload])->assertUnprocessable()->assertDontSee($foreign->studentProfile->user->name_en);
        }
        $foreignLesson = $this->other->classSessions()->firstOrFail();
        $this->postJson('/sample-alpha/attendance/'.$foreignLesson->id.'/open', ['confirmed' => true])->assertNotFound();
        $this->get('/sample-alpha/qr/'.$foreign->identifier)->assertNotFound();
        $foreignRecord = $this->other->attendanceRecords()->firstOrFail();
        $this->postJson($this->url().'/records/'.$foreignRecord->id.'/correct', ['status' => 'absent', 'reason' => 'Test correction', 'confirmed' => true, 'expected_revision' => 1])->assertNotFound();
    }

    public function test_enrollment_roster_account_status_and_withdrawal_are_rechecked_on_confirmation(): void
    {
        $this->open();
        $ticket = $this->preview();
        $this->student->enrollments()->where('group_id', $this->lesson->group_id)->update(['left_at' => now()]);
        $this->mark($ticket)->assertUnprocessable();
        $this->student->enrollments()->where('group_id', $this->lesson->group_id)->update(['left_at' => null]);
        $this->student->rosterEntries()->where('class_session_id', $this->lesson->id)->update(['withdrawn_at' => now()]);
        $this->mark($ticket)->assertUnprocessable();
        $this->student->rosterEntries()->where('class_session_id', $this->lesson->id)->update(['withdrawn_at' => null]);
        $this->student->user->forceFill(['status' => 'suspended'])->save();
        $this->mark($ticket)->assertUnprocessable();
        $this->assertFalse(AttendanceRecord::forTenant($this->tenant)->where('class_session_id', $this->lesson->id)->exists());
    }

    public function test_card_rotation_revokes_old_links_and_pending_previews_without_changing_credentials(): void
    {
        $this->open();
        $ticket = $this->preview();
        $old = $this->card();
        $account = $this->student->user;
        $hash = $account->password;
        $version = $account->auth_version;
        $previousCards = $this->student->cards()->count();
        $this->postJson('/sample-alpha/students/'.$this->student->id.'/card/rotate', ['confirmed' => true])->assertOk();
        $this->assertNotSame($old, $this->card());
        $this->assertSame(1, $this->student->cards()->whereNull('revoked_at')->count());
        $this->assertSame($previousCards + 1, $this->student->cards()->count());
        $this->get('/sample-alpha/qr/'.$old)->assertNotFound();
        $this->mark($ticket)->assertUnprocessable();
        $this->assertSame($hash, $account->fresh()->password);
        $this->assertSame($version, $account->fresh()->auth_version);
        $this->mark($this->preview())->assertOk();
    }

    public function test_students_cannot_read_peers_cards_update_windows_or_rotate_cards(): void
    {
        $peer = $this->tenant->studentProfiles()->where('id', '!=', $this->student->id)->firstOrFail();
        $account = $this->student->user;
        $account->forceFill(['must_change_password' => false])->save();
        $this->actingAs($account)->withSession(['identity.web.version' => $account->auth_version]);
        $this->get('/sample-alpha/'.$this->student->slug.'/card')->assertOk();
        $this->get('/sample-alpha/'.$peer->slug.'/card')->assertNotFound();
        $this->get('/sample-alpha/qr/'.$peer->cards()->whereNull('revoked_at')->firstOrFail()->identifier)->assertNotFound();
        $this->get($this->url())->assertForbidden();
        $this->postJson($this->url().'/open', ['confirmed' => true])->assertForbidden();
        $this->postJson('/sample-alpha/students/'.$this->student->id.'/card/rotate', ['confirmed' => true])->assertForbidden();
        $this->get('/sample-alpha/groups/'.$this->lesson->group_id.'/cards')->assertForbidden();
    }

    public function test_closed_expired_reopened_and_cancelled_sessions_reject_stale_tickets(): void
    {
        $this->open();
        $ticket = $this->preview();
        $this->postJson($this->url().'/close', ['confirmed' => true])->assertOk();
        $this->mark($ticket)->assertUnprocessable();
        $this->open();
        $this->mark($ticket)->assertUnprocessable();
        $ticket = $this->preview();
        $this->travel(6)->minutes();
        $this->mark($ticket)->assertUnprocessable();
        $ticket = $this->preview();
        $this->lesson->forceFill(['starts_at' => '2026-11-07 17:00:00', 'ends_at' => '2026-11-07 18:00:00'])->save();
        $this->mark($ticket)->assertUnprocessable();
        $this->lesson->forceFill(['status' => 'cancelled'])->save();
        $this->mark($ticket)->assertUnprocessable();
        $this->assertFalse(AttendanceRecord::forTenant($this->tenant)->where('class_session_id', $this->lesson->id)->exists());
    }

    public function test_manual_fallback_supports_all_statuses_and_corrections_keep_audited_revision_history(): void
    {
        $this->open();
        $ticket = $this->postJson($this->url().'/lookup', ['student_id' => $this->student->id])->assertOk()->json('ticket');
        $this->mark($ticket, 'absent')->assertOk();
        $record = AttendanceRecord::forTenant($this->tenant)->where('class_session_id', $this->lesson->id)->firstOrFail();
        $this->assertSame('manual', $record->source);
        $url = $this->url().'/records/'.$record->id.'/correct';
        $this->postJson($url, ['status' => 'late', 'expected_revision' => 1, 'confirmed' => true])->assertUnprocessable();
        foreach (['late', 'excused', 'present'] as $index => $status) {
            $this->postJson($url, ['status' => $status, 'expected_revision' => $index + 1, 'confirmed' => true, 'reason' => 'Verified correction'])->assertOk();
        }
        $this->assertSame(4, $record->fresh()->revision);
        $this->assertSame(4, $record->changes()->count());
        $this->postJson($url, ['status' => 'absent', 'expected_revision' => 1, 'confirmed' => true, 'reason' => 'Stale correction'])->assertConflict();
        $this->get($this->url().'/records/'.$record->id.'/history')->assertOk()->assertJsonCount(4, 'changes.data');
        $this->get($this->url().'/export')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->get($this->url().'/report')->assertOk()->assertInertia(fn (Assert $p) => $p->where('report', true)->where('roster.data.0.attendance.status', 'present'));
    }

    public function test_admin_uses_explicit_tenant_context_and_tickets_are_bound_to_the_operator(): void
    {
        $this->open();
        $ticket = $this->preview();
        $admin = PlatformAdmin::firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($admin, 'admin')->withSession(['identity.admin.version' => $admin->auth_version]);
        $base = '/admin/tenants/'.$this->tenant->id.'/attendance/'.$this->lesson->id;
        $this->postJson($base.'/confirm', ['ticket' => $ticket, 'status' => 'present', 'confirmed' => true, 'verified' => true])->assertUnprocessable();
        $ticket = $this->postJson($base.'/lookup', ['student_id' => $this->student->id])->assertOk()->json('ticket');
        $this->postJson($base.'/confirm', ['ticket' => $ticket, 'status' => 'present', 'confirmed' => true, 'verified' => true])->assertOk();
        $record = AttendanceRecord::forTenant($this->tenant)->where('class_session_id', $this->lesson->id)->firstOrFail();
        $this->assertSame($admin->id, $record->marked_by_admin_id);
        $this->assertNull($record->marked_by_user_id);
        $this->get('/admin/tenants/'.$this->other->id.'/attendance/'.$this->lesson->id)->assertNotFound();
    }

    public function test_archived_students_remain_in_staff_history_and_reports_but_cards_stop_resolving(): void
    {
        $this->open();
        $this->mark($this->preview())->assertOk();
        $identifier = $this->card();
        $this->student->user->delete();
        $this->student->delete();
        $this->get($this->url().'/report')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('roster.data.0.attendance.status', 'present')->where('roster.data.0.eligible', false));
        $this->assertStringContainsString($this->student->user->name_ar, $this->get($this->url().'/export')->assertOk()->streamedContent());
        $this->get('/sample-alpha/qr/'.$identifier)->assertNotFound();
        $this->postJson($this->url().'/lookup', ['payload' => $identifier])->assertUnprocessable();
    }

    public function test_database_rejects_multiple_active_cards_and_cross_tenant_profile_references(): void
    {
        foreach ([
            ['tenant_id' => $this->tenant->id, 'student_profile_id' => $this->student->id],
            ['tenant_id' => $this->other->id, 'student_profile_id' => $this->student->id],
        ] as $values) {
            try {
                DB::table('student_cards')->insert([...$values, 'identifier' => bin2hex(random_bytes(16)), 'created_at' => now(), 'updated_at' => now()]);
                $this->fail('Database accepted an invalid card.');
            } catch (QueryException $exception) {
                $this->assertContains($exception->errorInfo[1], [1062, 1452]);
            }
        }
    }
}
