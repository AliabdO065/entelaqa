<?php

namespace App\Actions;

use App\Enums\AccountStatus;
use App\Models\AttendanceRecord;
use App\Models\PlatformAdmin;
use App\Models\StudentFeeCharge;
use App\Models\StudentFeePlan;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\FinancePolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class AccrueStudentFees
{
    public int $created = 0;

    /** Lifecycle callers already hold the tenant lock; reactivation never restarts billing silently. */
    public function stop(Tenant $tenant, ?int $student = null): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Stopping billing requires the lifecycle tenant transaction.');
        }
        // Internal lifecycle side effect only: no monetary data is returned to the operator.
        // The caller has already authorized the workspace/student and owns the tenant lock.
        $query = DB::table('student_fee_plans')->where('tenant_id', $tenant->id)->whereNull('ended_on');
        if ($student !== null) {
            $query->where('student_profile_id', $student);
        }
        $query->update(['ended_on' => now($tenant->timezone)->toDateString(), 'ended_at' => now(), 'updated_at' => now()]);
    }

    /** Caller owns the tenant lock. Every generated source is permanently unique. */
    public function plan(Tenant $tenant, StudentFeePlan $plan, int $limit = 200): bool
    {
        $this->created = 0;
        $today = CarbonImmutable::now($tenant->timezone)->startOfDay();
        $end = $plan->ended_on ? $today->min(CarbonImmutable::parse($plan->ended_on->toDateString(), $tenant->timezone)) : $today;
        $start = CarbonImmutable::parse($plan->starts_on->toDateString(), $tenant->timezone);
        if ($start->gt($end) || ! $plan->student || $plan->student->trashed() || ! $plan->student->user || $plan->student->user->status !== AccountStatus::Active) {
            return false;
        }
        if ($plan->kind === 'monthly') {
            $existing = StudentFeeCharge::forTenant($tenant)->where('student_profile_id', $plan->student_profile_id)->where('kind', 'monthly')->pluck('source_key')->flip();
            for ($date = $start->startOfMonth(); $date->lte($end); $date = $date->addMonth()) {
                if (isset($existing['m:'.$date->format('Y-m')])) {
                    continue;
                }
                if ($this->created >= $limit) {
                    return true;
                }
                $this->charge($plan, 'm:'.$date->format('Y-m'), $date->max($start)->toDateString());
            }
        } elseif ($plan->kind === 'course') {
            $this->charge($plan, 'c:'.$plan->id, $start->toDateString());
        } else {
            $records = AttendanceRecord::query()->where('attendance_records.tenant_id', $tenant->id)->where('attendance_records.student_profile_id', $plan->student_profile_id)
                ->whereIn('attendance_records.status', ['present', 'late'])->join('class_sessions as s', fn ($join) => $join->on('s.tenant_id', '=', 'attendance_records.tenant_id')->on('s.id', '=', 'attendance_records.class_session_id'))
                ->where('s.starts_at', '>=', $start->utc())->where('s.starts_at', '<', $end->addDay()->utc())->where('s.starts_at', '<=', $plan->ended_at?->min(now()) ?? now())->where('s.status', '<>', 'cancelled')
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('student_fee_charges as fc')->whereColumn('fc.tenant_id', 'attendance_records.tenant_id')->whereColumn('fc.student_profile_id', 'attendance_records.student_profile_id')->whereColumn('fc.class_session_id', 's.id'))
                ->orderBy('s.id')->limit($limit + 1)->get(['s.id', 's.starts_at']);
            foreach ($records->take($limit) as $record) {
                $this->charge($plan, 's:'.$record->id, CarbonImmutable::parse($record->starts_at, 'UTC')->setTimezone($tenant->timezone)->toDateString(), $record->id);
            }

            return $records->count() > $limit;
        }

        return false;
    }

    public function batch(Tenant $tenant, int $after = 0, User|PlatformAdmin|null $actor = null): array
    {
        return DB::transaction(function () use ($tenant, $after, $actor) {
            $tenant = Tenant::withTrashed()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            if ($tenant->trashed() || $tenant->status !== AccountStatus::Active) {
                return ['more' => false, 'after' => $after];
            }
            if ($actor) {
                $fresh = $actor->fresh();
                abort_unless($fresh && $fresh->auth_version === $actor->auth_version, 403);
                Gate::forUser($fresh)->authorize('manage', [FinancePolicy::class, $tenant]);
            }
            $plans = StudentFeePlan::forTenant($tenant)->where('id', '>', $after)->with(['student.user'])->orderBy('id')->limit(101)->get();
            $budget = 200;
            foreach ($plans->take(100) as $plan) {
                if ($this->plan($tenant, $plan, $budget)) {
                    return ['more' => true, 'after' => $plan->id - 1];
                }
                $budget -= $this->created;
                $after = $plan->id;
                if ($budget <= 0) {
                    return ['more' => true, 'after' => $after];
                }
            }

            return ['more' => $plans->count() > 100, 'after' => $after];
        });
    }

    private function charge(StudentFeePlan $plan, string $source, string $due, ?int $session = null): void
    {
        if (! StudentFeeCharge::forTenant($plan->tenant_id)->where('student_profile_id', $plan->student_profile_id)->where('source_key', $source)->exists()) {
            (new StudentFeeCharge)->forceFill(['tenant_id' => $plan->tenant_id, 'student_profile_id' => $plan->student_profile_id, 'source_key' => $source, 'student_fee_plan_id' => $plan->id, 'class_session_id' => $session, 'kind' => $plan->kind, 'due_on' => $due, 'amount' => $plan->amount])->save();
            $this->created++;
        }
    }
}
