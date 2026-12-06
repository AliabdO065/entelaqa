<?php

namespace Tests\Database;

use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\FinanceAllocation;
use App\Models\FinanceEntry;
use App\Models\PlatformAdmin;
use App\Models\PlatformFinanceEntry;
use App\Models\SessionRosterEntry;
use App\Models\StudentFeeCharge;
use App\Models\StudentFeePlan;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FinanceTest extends TestCase
{
    private Tenant $tenant;

    private User $owner;

    private StudentProfile $student;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_MYSQL_SCHEMA_TESTS') !== '1') {
            $this->markTestSkipped('Owned disposable MySQL required.');
        }
        $this->assertMatchesRegularExpression('/^othtas_schema_test_[a-z0-9_]+$/', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        $this->travelTo(Carbon::parse('2026-12-03 12:00:00', 'UTC'));
        $this->beforeApplicationDestroyed(fn () => $this->travelBack());
        $this->tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
        $this->owner = $this->tenant->owner;
        $this->student = StudentProfile::forTenant($this->tenant)->orderBy('id')->firstOrFail();
        $this->login($this->owner);
    }

    private function login(User|PlatformAdmin $user): void
    {
        $user->forceFill(['must_change_password' => false])->save();
        $guard = $user instanceof PlatformAdmin ? 'admin' : 'web';
        $this->actingAs($user, $guard)->withSession(['identity.'.$guard.'.version' => $user->auth_version]);
    }

    private function plan(string $kind = 'monthly', string $amount = '300.00', array $extra = []): array
    {
        $data = [...['student_ids' => [$this->student->id], 'kind' => $kind, 'amount' => $amount, 'starts_on' => '2026-12-03', 'label' => null, 'confirmed' => true, 'request_key' => (string) Str::uuid()], ...$extra];
        $data['expected_plans'] = collect($data['student_ids'])->mapWithKeys(fn ($id) => [$id => StudentFeePlan::forTenant($this->tenant)->where('student_profile_id', $id)->whereNull('ended_on')->value('id')])->all();
        $this->postJson('/sample-alpha/finance/plan', $data)->assertOk();

        return $data;
    }

    public function test_arabic_finance_search_preserves_balances_literals_and_tenant_boundaries(): void
    {
        $this->student->user->forceFill(['name_ar' => 'سارة رحمن', 'name_en' => 'Sara Rahman'])->save();
        $other = Tenant::whereSlug('sample-beta')->firstOrFail()->studentProfiles()->firstOrFail();
        $other->user->forceFill(['name_ar' => 'سارة رحمن', 'name_en' => 'Sara Rahman'])->save();
        $this->plan();
        $this->receipt('100.00');
        foreach (['سارة رحمن', 'Sara Rahman', $this->student->user->username] as $search) {
            $this->get('/sample-alpha/finance?'.http_build_query(['month' => '2026-12', 'search' => $search]))->assertOk()
                ->assertInertia(fn (Assert $p) => $p->where('students.total', 1)->where('students.data.0.id', $this->student->id)->where('students.data.0.balance', '200.00')->where('summary.net', '100.00'));
        }
        foreach (['🚀', '%_', 'طالب غير موجود'] as $search) {
            $this->get('/sample-alpha/finance?'.http_build_query(['month' => '2026-12', 'search' => $search]))->assertOk()
                ->assertInertia(fn (Assert $p) => $p->where('students.total', 0)->where('summary.net', '100.00'));
        }
    }

    private function receipt(string $amount = '300.00', array $extra = []): array
    {
        $data = [...['student_id' => $this->student->id, 'amount' => $amount, 'paid_on' => '2026-12-03', 'request_key' => (string) Str::uuid()], ...$extra];
        $this->postJson('/sample-alpha/finance/receipt', $data)->assertOk();

        return $data;
    }

    public function test_three_fee_types_can_coexist_and_monthly_is_deduplicated_across_retries_and_plan_changes(): void
    {
        $payload = $this->plan();
        $this->postJson('/sample-alpha/finance/plan', $payload)->assertOk();
        $this->postJson('/sample-alpha/finance/sync', [])->assertOk();
        $this->assertSame(1, StudentFeeCharge::forTenant($this->tenant)->count());
        $this->plan('monthly', '450.00');
        $this->assertSame('300.00', StudentFeeCharge::forTenant($this->tenant)->first()->amount);
        $this->assertSame(1, StudentFeePlan::forTenant($this->tenant)->whereNull('ended_on')->count());
        $this->travelTo(Carbon::parse('2027-01-03 12:00:00', 'UTC'));
        $this->postJson('/sample-alpha/finance/sync', [])->assertOk();
        $this->assertSame(['300.00', '450.00'], StudentFeeCharge::forTenant($this->tenant)->orderBy('due_on')->pluck('amount')->all());
    }

    public function test_course_is_charged_once_and_repeated_request_keys_cannot_change_the_batch(): void
    {
        $payload = $this->plan('course', '850.00');
        $this->postJson('/sample-alpha/finance/plan', $payload)->assertOk();
        $this->postJson('/sample-alpha/finance/sync', [])->assertOk();
        $this->assertSame(1, StudentFeeCharge::forTenant($this->tenant)->count());
        $this->postJson('/sample-alpha/finance/plan', [...$payload, 'amount' => '851.00'])->assertUnprocessable();
        $other = StudentProfile::forTenant($this->tenant)->where('id', '<>', $this->student->id)->firstOrFail();
        $this->postJson('/sample-alpha/finance/plan', [...$payload, 'student_ids' => [$other->id]])->assertUnprocessable();
    }

    public function test_per_lesson_uses_only_confirmed_present_and_late_records_and_never_get_requests(): void
    {
        $group = $this->tenant->groups()->firstOrFail();
        foreach (['present', 'late', 'absent', 'excused'] as $index => $status) {
            $session = ClassSession::factory()->forTenant($this->tenant)->create(['group_id' => $group->id, 'starts_at' => '2026-12-02 '.(10 + $index).':00:00', 'ends_at' => '2026-12-02 '.(11 + $index).':00:00']);
            SessionRosterEntry::factory()->forTenant($this->tenant)->create(['class_session_id' => $session->id, 'student_profile_id' => $this->student->id]);
            AttendanceRecord::factory()->forTenant($this->tenant)->create(['class_session_id' => $session->id, 'student_profile_id' => $this->student->id, 'status' => $status, 'marked_by_user_id' => $this->owner->id, 'marked_at' => '2026-12-02 16:00:00']);
        }
        $this->plan('session', '45.25', ['starts_on' => '2026-12-01']);
        $this->assertSame(2, StudentFeeCharge::forTenant($this->tenant)->count());
        $this->get('/sample-alpha/finance')->assertOk();
        $this->get('/sample-alpha/finance')->assertOk();
        $this->postJson('/sample-alpha/finance/sync', [])->assertOk();
        $this->assertSame(2, StudentFeeCharge::forTenant($this->tenant)->count());
        $this->assertSame('90.50', DB::table('student_fee_charges')->where('tenant_id', $this->tenant->id)->sum('amount'));
    }

    public function test_partial_receipts_exact_totals_and_expenses_produce_real_net_and_payment_states(): void
    {
        $this->plan('monthly', '100.10');
        $this->receipt('40.05');
        $this->postJson('/sample-alpha/finance/expense', ['amount' => '10.01', 'paid_on' => '2026-12-03', 'category' => 'materials', 'description' => 'PRIVATE expense note', 'request_key' => (string) Str::uuid()])->assertOk();
        $this->get('/sample-alpha/finance?month=2026-12')->assertOk()->assertInertia(fn (Assert $p) => $p->where('summary.received', '40.05')->where('summary.expenses', '10.01')->where('summary.net', '30.04')->where('summary.balance', '60.05')->where('summary.partial_count', 1)->where('students.data.1.status', 'partial')->where('students.data.1.balance', '60.05'));
        $this->assertStringNotContainsString('PRIVATE expense note', DB::table('finance_entries')->where('kind', 'expense')->value('description'));
        $this->receipt('60.05');
        $this->get('/sample-alpha/finance')->assertInertia(fn (Assert $p) => $p->where('summary.balance', '0.00')->where('summary.paid_count', 1));
        $this->assertSame('100.10', (string) FinanceAllocation::forTenant($this->tenant)->sum('amount'));
    }

    public function test_receipt_retries_do_not_double_count_and_overpayment_is_rejected(): void
    {
        $this->plan();
        $data = $this->receipt('200.00');
        $this->postJson('/sample-alpha/finance/receipt', $data)->assertOk();
        $this->assertSame(1, FinanceEntry::forTenant($this->tenant)->count());
        $this->postJson('/sample-alpha/finance/receipt', [...$data, 'amount' => '100.00'])->assertUnprocessable();
        $this->postJson('/sample-alpha/finance/receipt', ['student_id' => $this->student->id, 'amount' => '100.01', 'paid_on' => '2026-12-03', 'request_key' => (string) Str::uuid()])->assertUnprocessable();
        $this->assertSame('200.00', (string) FinanceEntry::forTenant($this->tenant)->sum('amount'));
    }

    public function test_void_preserves_history_and_adjustments_cannot_erase_applied_money_or_ignore_revisions(): void
    {
        $this->plan();
        $this->receipt('100.00');
        $charge = StudentFeeCharge::forTenant($this->tenant)->firstOrFail();
        $this->postJson('/sample-alpha/finance/'.$charge->id.'/adjust', ['amount' => '99.99', 'reason' => 'Correct amount', 'confirmed' => true, 'expected_revision' => 1])->assertUnprocessable();
        $this->postJson('/sample-alpha/finance/'.$charge->id.'/adjust', ['amount' => '250.00', 'reason' => 'Correct amount', 'confirmed' => true, 'expected_revision' => 1])->assertOk();
        $this->postJson('/sample-alpha/finance/'.$charge->id.'/adjust', ['amount' => '200.00', 'reason' => 'Stale amount', 'confirmed' => true, 'expected_revision' => 1])->assertConflict();
        $entry = FinanceEntry::forTenant($this->tenant)->firstOrFail();
        $this->postJson('/sample-alpha/finance/'.$entry->id.'/void', ['reason' => 'Recorded twice', 'confirmed' => true])->assertOk();
        $this->assertSame(1, FinanceEntry::forTenant($this->tenant)->count());
        $this->assertSame(1, FinanceAllocation::forTenant($this->tenant)->count());
        $this->get('/sample-alpha/finance')->assertInertia(fn (Assert $p) => $p->where('summary.received', '0.00')->where('summary.balance', '250.00'));
    }

    public function test_students_and_foreign_owners_cannot_read_or_modify_finances(): void
    {
        $this->plan();
        $this->get('/sample-beta/finance')->assertNotFound();
        $foreign = StudentProfile::where('tenant_id', '<>', $this->tenant->id)->firstOrFail();
        $this->postJson('/sample-alpha/finance/plan', ['student_ids' => [$foreign->id], 'kind' => 'course', 'amount' => '10.00', 'starts_on' => '2026-12-03', 'confirmed' => true, 'request_key' => (string) Str::uuid()])->assertUnprocessable();
        $this->get('/sample-alpha/finance/students/'.$foreign->id.'/charges')->assertNotFound();
        $this->login($this->student->user);
        $this->get('/sample-alpha/finance')->assertForbidden();
        $this->get('/sample-alpha/finance/students/'.$this->student->id.'/charges')->assertForbidden();
        $this->postJson('/sample-alpha/finance/expense', ['amount' => '5.00'])->assertForbidden();
        $this->get('/admin/finance')->assertRedirect('/admin/login');
    }

    public function test_platform_money_is_separate_and_admin_uses_explicit_tenant_context(): void
    {
        $this->plan();
        $this->receipt();
        $admin = PlatformAdmin::firstOrFail();
        $this->login($admin);
        $this->get('/admin/finance')->assertOk()->assertInertia(fn (Assert $p) => $p->where('platform', true)->where('students', null)->where('summary.received', '0.00'));
        $this->get('/admin/tenants/'.$this->tenant->id.'/finance')->assertOk()->assertInertia(fn (Assert $p) => $p->where('platform', false)->where('summary.received', '300.00'));
        $this->postJson('/admin/finance/receipt', ['amount' => '1000.00', 'paid_on' => '2026-12-03', 'description' => 'Platform income', 'request_key' => (string) Str::uuid()])->assertOk();
        $this->postJson('/admin/finance/expense', ['amount' => '1250.00', 'paid_on' => '2026-12-03', 'category' => 'hosting', 'description' => 'Platform hosting', 'request_key' => (string) Str::uuid()])->assertOk();
        $this->get('/admin/finance')->assertInertia(fn (Assert $p) => $p->where('summary.net', '-250.00'));
        $this->assertSame(2, PlatformFinanceEntry::count());
        $this->assertSame(1, FinanceEntry::forTenant($this->tenant)->count());
    }

    public function test_archiving_does_not_erase_money_or_restart_billing_on_restore(): void
    {
        $this->plan();
        $this->receipt('100.00');
        $this->postJson('/sample-alpha/students/'.$this->student->id.'/operation', ['action' => 'archive', 'confirmed' => true])->assertOk();
        $this->travelTo(Carbon::parse('2027-02-03 12:00:00', 'UTC'));
        $this->postJson('/sample-alpha/students/'.$this->student->id.'/operation', ['action' => 'restore', 'confirmed' => true])->assertOk();
        $this->postJson('/sample-alpha/finance/sync', [])->assertOk();
        $this->assertSame(1, StudentFeeCharge::forTenant($this->tenant)->count());
        $this->assertSame(0, StudentFeePlan::forTenant($this->tenant)->whereNull('ended_on')->count());
        $this->get('/sample-alpha/finance')->assertInertia(fn (Assert $p) => $p->where('summary.balance', '200.00'));
    }

    public function test_validation_rejects_future_dates_precision_identity_overrides_and_accepts_arabic_amounts(): void
    {
        $this->plan('monthly', '٣٠٠٫٥٠');
        $this->assertSame('300.50', StudentFeeCharge::forTenant($this->tenant)->first()->amount);
        foreach (['-1', '1.001', '1e3', '0', '999999999999'] as $amount) {
            $this->postJson('/sample-alpha/finance/expense', ['amount' => $amount, 'paid_on' => '2026-12-03', 'category' => 'other', 'description' => 'Test', 'request_key' => (string) Str::uuid()])->assertUnprocessable();
        }
        $this->postJson('/sample-alpha/finance/expense', ['amount' => '5.00', 'paid_on' => '2026-12-04', 'category' => 'other', 'description' => 'Test', 'request_key' => (string) Str::uuid()])->assertUnprocessable();
        $this->postJson('/sample-alpha/finance/receipt', ['amount' => '5.00', 'student_id' => $this->student->id, 'paid_on' => '2026-12-03', 'tenant_id' => $this->tenant->id, 'request_key' => (string) Str::uuid()])->assertUnprocessable();
        $this->assertSame('-10.01', Money::decimal(-1001));
    }

    public function test_database_rejects_cross_tenant_allocations_and_negative_amounts(): void
    {
        $this->plan();
        $this->receipt('100.00');
        $row = FinanceAllocation::forTenant($this->tenant)->firstOrFail();
        try {
            $row->replicate()->forceFill(['tenant_id' => Tenant::whereSlug('sample-beta')->firstOrFail()->id])->save();
            $this->fail('Cross tenant allocation accepted');
        } catch (QueryException $e) {
            $this->assertSame(1452, $e->errorInfo[1]);
        }
        try {
            DB::table('student_fee_charges')->where('id', $row->student_fee_charge_id)->update(['amount' => '-1.00']);
            $this->fail('Negative charge accepted');
        } catch (QueryException $e) {
            $this->assertSame(3819, $e->errorInfo[1]);
        }
    }

    public function test_different_students_in_one_workspace_can_have_all_three_arrangements(): void
    {
        $other = StudentProfile::forTenant($this->tenant)->where('id', '<>', $this->student->id)->firstOrFail();
        $third = StudentProfile::factory()->forTenant($this->tenant)->create();
        $this->plan('monthly', '200.00');
        $this->plan('course', '500.00', ['student_ids' => [$other->id]]);
        $this->plan('session', '40.00', ['student_ids' => [$third->id]]);
        $this->assertSame(['course', 'monthly', 'session'], StudentFeePlan::forTenant($this->tenant)->whereNull('ended_on')->orderBy('kind')->pluck('kind')->all());
        $this->assertSame(2, StudentFeeCharge::forTenant($this->tenant)->count());
    }

    public function test_receipts_apply_to_oldest_dues_and_monthly_cash_does_not_rewrite_payment_dates(): void
    {
        $this->plan('monthly', '300.00', ['starts_on' => '2026-11-01']);
        $this->receipt('300.00');
        $allocation = FinanceAllocation::forTenant($this->tenant)->firstOrFail();
        $this->assertSame('2026-11-01', $allocation->charge->due_on->toDateString());
        $this->get('/sample-alpha/finance?month=2026-11')->assertInertia(fn (Assert $p) => $p->where('summary.received', '0.00')->where('summary.balance', '300.00'));
        $this->get('/sample-alpha/finance?month=2026-12')->assertInertia(fn (Assert $p) => $p->where('summary.received', '300.00')->where('summary.balance', '300.00'));
    }

    public function test_stopping_fees_keeps_the_student_active_and_does_not_generate_future_months(): void
    {
        $this->plan();
        $this->postJson('/sample-alpha/finance/stop', ['student_id' => $this->student->id, 'expected_plan_id' => StudentFeePlan::forTenant($this->tenant)->firstOrFail()->id, 'reason' => 'Temporary break', 'confirmed' => true])->assertOk();
        $this->assertSame('active', $this->student->user->fresh()->status->value);
        $this->travelTo(Carbon::parse('2027-02-03 12:00:00', 'UTC'));
        $this->postJson('/sample-alpha/finance/sync', [])->assertOk();
        $this->assertSame(1, StudentFeeCharge::forTenant($this->tenant)->count());
        $this->receipt('300.00', ['paid_on' => '2027-02-03']);
        $this->get('/sample-alpha/finance')->assertInertia(fn (Assert $p) => $p->where('summary.balance', '0.00'));
    }

    public function test_workspace_suspension_stops_billing_without_losing_existing_receipts(): void
    {
        $this->plan();
        $this->receipt('100.00');
        $this->login(PlatformAdmin::firstOrFail());
        $this->post('/admin/tenants/'.$this->tenant->id.'/lifecycle', ['action' => 'suspend'])->assertRedirect();
        $this->get('/admin/tenants/'.$this->tenant->id.'/finance')->assertOk()->assertInertia(fn (Assert $p) => $p->where('canManage', false)->where('summary.balance', '200.00'));
        $this->postJson('/admin/tenants/'.$this->tenant->id.'/finance/expense', ['amount' => '5.00'])->assertForbidden();
        $this->travelTo(Carbon::parse('2027-02-03 12:00:00', 'UTC'));
        $this->post('/admin/tenants/'.$this->tenant->id.'/lifecycle', ['action' => 'reactivate'])->assertRedirect();
        $this->login($this->owner->fresh());
        $this->postJson('/sample-alpha/finance/sync', [])->assertOk();
        $this->assertSame(1, StudentFeeCharge::forTenant($this->tenant)->count());
        $this->assertSame(1, FinanceEntry::forTenant($this->tenant)->count());
    }

    public function test_report_queries_and_payloads_are_bounded_and_factories_keep_tenant_links(): void
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->get('/sample-alpha/finance')->assertOk();
        $small = count(DB::getQueryLog());
        DB::disableQueryLog();
        StudentProfile::factory()->count(25)->forTenant($this->tenant)->create();
        $allocation = FinanceAllocation::factory()->forTenant($this->tenant)->create();
        $this->assertSame($allocation->student_profile_id, $allocation->receipt->student_profile_id);
        $this->assertSame($allocation->student_profile_id, $allocation->charge->student_profile_id);
        $this->assertSame(1, PlatformFinanceEntry::factory()->create()->administrator()->count());
        DB::enableQueryLog();
        DB::flushQueryLog();
        $response = $this->get('/sample-alpha/finance')->assertOk()->assertInertia(fn (Assert $p) => $p->has('students.data', 20));
        $large = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertLessThanOrEqual($small + 5, $large);
        $this->assertLessThanOrEqual(35, $large);
        $this->assertLessThan(100000, strlen($response->getContent()));
    }

    public function test_financial_history_cannot_be_dropped_by_rollback(): void
    {
        $this->plan();
        $migration = require base_path('database/migrations/2026_12_03_000018_create_simple_finance.php');
        $this->expectException(\RuntimeException::class);
        $migration->down();
    }

    public function test_stale_arrangements_cannot_create_an_extra_course_or_stop_a_newer_arrangement(): void
    {
        $old = $this->plan('course', '300.00');
        $first = StudentFeePlan::forTenant($this->tenant)->whereNull('ended_on')->firstOrFail();
        $this->postJson('/sample-alpha/finance/plan', [...$old, 'request_key' => (string) Str::uuid(), 'amount' => '400.00'])->assertConflict();
        $this->assertSame(1, StudentFeeCharge::forTenant($this->tenant)->count());
        $this->plan('course', '400.00');
        $this->postJson('/sample-alpha/finance/stop', ['student_id' => $this->student->id, 'expected_plan_id' => $first->id, 'reason' => 'Stale stop', 'confirmed' => true])->assertConflict();
        $this->assertSame(1, StudentFeePlan::forTenant($this->tenant)->whereNull('ended_on')->count());
    }

    public function test_manipulated_foreign_charge_receipt_and_student_ids_fail_closed(): void
    {
        $this->plan();
        $beta = Tenant::whereSlug('sample-beta')->firstOrFail();
        $learner = StudentProfile::forTenant($beta)->firstOrFail();
        $this->login($beta->owner);
        $this->postJson('/sample-beta/finance/plan', ['student_ids' => [$learner->id], 'expected_plans' => [$learner->id => null], 'kind' => 'monthly', 'amount' => '100.00', 'starts_on' => '2026-12-03', 'confirmed' => true, 'request_key' => (string) Str::uuid()])->assertOk();
        $this->postJson('/sample-beta/finance/expense', ['amount' => '10.00', 'paid_on' => '2026-12-03', 'category' => 'other', 'description' => 'Private other workspace', 'request_key' => (string) Str::uuid()])->assertOk();
        $foreignCharge = StudentFeeCharge::forTenant($beta)->firstOrFail();
        $foreignEntry = FinanceEntry::forTenant($beta)->firstOrFail();
        $this->login($this->owner);
        $this->postJson('/sample-alpha/finance/'.$foreignCharge->id.'/adjust', ['amount' => '1.00', 'reason' => 'Bad foreign edit', 'expected_revision' => 1, 'confirmed' => true])->assertNotFound();
        $this->postJson('/sample-alpha/finance/'.$foreignEntry->id.'/void', ['reason' => 'Bad foreign void', 'confirmed' => true])->assertNotFound();
        $this->postJson('/sample-alpha/finance/receipt', ['student_id' => $learner->id, 'amount' => '1.00', 'paid_on' => '2026-12-03', 'request_key' => (string) Str::uuid()])->assertNotFound();
    }
}
