<?php

namespace App\Support;

use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class SalaryCalculator
{
    public function quote(Tenant $tenant, User $teacher, string $month): ?array
    {
        $first = $month.'-01';
        $plan = DB::table('instructor_salary_plans')->where('tenant_id', $tenant->id)->where('teacher_id', $teacher->id)->where('effective_month', '<=', $first)->orderByDesc('effective_month')->first();
        if (! $plan) {
            return null;
        }
        $start = CarbonImmutable::parse($first, $tenant->timezone);
        $end = $start->addMonth();
        $sources = [];
        $units = 1;
        $basis = 0;
        if ($plan->basis === 'session') {
            $rows = DB::table('class_sessions as s')->where('s.tenant_id', $tenant->id)->where('s.teacher_id', $teacher->id)->where('s.status', 'completed')->where('s.ends_at', '>=', $start->utc())->where('s.ends_at', '<', $end->utc())->whereNotExists(fn ($q) => $q->selectRaw('1')->from('instructor_salary_sources as claimed')->whereColumn('claimed.tenant_id', 's.tenant_id')->whereColumn('claimed.class_session_id', 's.id'))->orderBy('s.id')->limit(10001)->get(['s.id']);
            abort_if($rows->count() > 10000, 422, __('operations.salary_limit'));
            $units = $rows->count();
            foreach ($rows as $row) {
                $sources[] = ['class_session_id' => $row->id, 'finance_entry_id' => null, 'amount' => '0.00'];
            }
        } elseif ($plan->basis === 'percentage') {
            $rows = DB::table('finance_entries as e')->join('student_profiles as s', fn ($j) => $j->on('s.tenant_id', '=', 'e.tenant_id')->on('s.id', '=', 'e.student_profile_id'))->where('e.tenant_id', $tenant->id)->where('s.assigned_teacher_user_id', $teacher->id)->where('e.kind', 'receipt')->whereNull('e.voided_at')->where('e.paid_on', '>=', $first)->where('e.paid_on', '<', $end->toDateString())->whereNotExists(fn ($q) => $q->selectRaw('1')->from('instructor_salary_sources as claimed')->whereColumn('claimed.tenant_id', 'e.tenant_id')->whereColumn('claimed.finance_entry_id', 'e.id'))->orderBy('e.id')->limit(10001)->get(['e.id', 'e.amount']);
            abort_if($rows->count() > 10000, 422, __('operations.salary_limit'));
            $units = $rows->count();
            foreach ($rows as $row) {
                $basis += Money::units((string) $row->amount);
                $sources[] = ['class_session_id' => null, 'finance_entry_id' => $row->id, 'amount' => (string) $row->amount];
            }
        }
        $rate = Money::units((string) $plan->rate);
        abort_if($basis > intdiv(PHP_INT_MAX - 5000, max($rate, 1)), 422, __('operations.salary_limit'));
        $amount = match ($plan->basis) {
            'monthly' => $rate,'session' => $rate * $units,'percentage' => intdiv($basis * $rate + 5000, 10000)
        };
        abort_if($amount > 999999999999, 422, __('operations.salary_limit'));
        $hash = hash('sha256', json_encode([$tenant->id, $teacher->id, $first, $plan->id, $plan->revision, $plan->basis, (string) $plan->rate, $units, $basis, $sources]));

        return ['plan_id' => $plan->id, 'revision' => $plan->revision, 'effective_month' => substr($plan->effective_month, 0, 7), 'basis' => $plan->basis, 'rate' => (string) $plan->rate, 'units' => $units, 'basis_amount' => Money::decimal($basis), 'amount' => Money::decimal($amount), 'quote' => $hash, 'sources' => $sources];
    }
}
