<?php

namespace App\Support;

use App\Models\FinanceEntry;
use App\Models\PlatformFinanceEntry;
use App\Models\StudentFeeCharge;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class FinanceReport
{
    public function data(?Tenant $tenant, array $filters): array
    {
        $month = CarbonImmutable::createFromFormat('!Y-m', $filters['month']);
        $start = $month->toDateString();
        $end = $month->endOfMonth()->toDateString();
        $entries = $tenant ? FinanceEntry::forTenant($tenant) : PlatformFinanceEntry::query();
        $totals = (clone $entries)->whereBetween('paid_on', [$start, $end])->whereNull('voided_at')->selectRaw("COALESCE(SUM(CASE WHEN kind='receipt' THEN amount ELSE 0 END),0) as received, COALESCE(SUM(CASE WHEN kind='expense' THEN amount ELSE 0 END),0) as expenses")->first();
        $categories = (clone $entries)->whereBetween('paid_on', [$start, $end])->whereNull('voided_at')->where('kind', 'expense')->groupBy('category')->selectRaw('category,SUM(amount) as amount')->orderByDesc('amount')->get()->map(fn ($r) => ['category' => $r->category, 'amount' => Money::decimal(Money::units((string) $r->amount))]);
        $history = (clone $entries)->whereBetween('paid_on', [$start, $end])->orderByDesc('paid_on')->orderByDesc('id')->paginate(15, ['*'], 'entries_page')->withQueryString();
        $names = $tenant ? StudentProfile::withTrashed()->forTenant($tenant)->whereIn('id', $history->getCollection()->pluck('student_profile_id')->filter())->with(['user' => fn ($q) => $q->withTrashed()->select('id', 'name_ar', 'name_en')])->get()->keyBy('id') : collect();
        $history->through(fn ($entry) => ['id' => $entry->id, 'kind' => $entry->kind, 'amount' => $entry->amount, 'paid_on' => $entry->paid_on->toDateString(), 'category' => $entry->category, 'description' => $entry->description, 'voided' => $entry->voided_at !== null, 'void_reason' => $entry->void_reason, 'student' => ($user = $tenant ? $names->get($entry->student_profile_id)?->user : null) ? ['ar' => $user->name_ar, 'en' => $user->name_en] : null]);
        $summary = ['received' => Money::decimal(Money::units((string) $totals->received)), 'expenses' => Money::decimal(Money::units((string) $totals->expenses)), 'net' => Money::decimal(Money::units((string) $totals->received) - Money::units((string) $totals->expenses)), 'due' => '0.00', 'paid' => '0.00', 'balance' => '0.00', 'paid_count' => 0, 'unpaid_count' => 0, 'partial_count' => 0];
        $students = null;
        if ($tenant) {
            $query = $this->students($tenant, $end);
            $aggregates = DB::query()->fromSub((clone $query)->selectRaw('COALESCE(d.total,0) as due_total, COALESCE(p.total,0) as paid_total'), 'balances')->selectRaw('COALESCE(SUM(due_total),0) as due, COALESCE(SUM(paid_total),0) as paid, SUM(due_total > 0 AND paid_total >= due_total) as paid_count, SUM(due_total > 0 AND paid_total = 0) as unpaid_count, SUM(paid_total > 0 AND paid_total < due_total) as partial_count')->first();
            $summary = [...$summary, 'due' => Money::decimal(Money::units((string) $aggregates->due)), 'paid' => Money::decimal(Money::units((string) $aggregates->paid)), 'balance' => Money::decimal(Money::units((string) $aggregates->due) - Money::units((string) $aggregates->paid)), 'paid_count' => (int) $aggregates->paid_count, 'unpaid_count' => (int) $aggregates->unpaid_count, 'partial_count' => (int) $aggregates->partial_count];
            if ($filters['search'] ?? '') {
                $query->whereHas('user', fn ($q) => DirectorySearch::text($q->withTrashed(), $filters['search'], ['name_ar', 'name_en'], ['username', 'mobile']));
            }
            $condition = match ($filters['status'] ?? '') {
                'paid' => 'COALESCE(d.total,0)>0 AND COALESCE(p.total,0)>=d.total','unpaid' => 'COALESCE(d.total,0)>0 AND COALESCE(p.total,0)=0','partial' => 'COALESCE(p.total,0)>0 AND p.total<d.total','unconfigured' => 'fp.id IS NULL AND COALESCE(d.total,0)=0',default => null
            };
            if ($condition) {
                $query->whereRaw($condition);
            }
            $columns = [
                'students' => User::select('name_ar')->withTrashed()->whereColumn('users.id', 'student_profiles.user_id')->whereColumn('users.tenant_id', 'student_profiles.tenant_id')->limit(1),
                'fnPlanColumn' => 'fp.amount', 'fnDue' => DB::raw('COALESCE(d.total,0)'), 'fnPaidTotal' => DB::raw('COALESCE(p.total,0)'),
                'fnBalance' => DB::raw('COALESCE(d.total,0)-COALESCE(p.total,0)'),
            ];
            $column = $columns[$filters['sort'] ?? ''] ?? 'student_profiles.id';
            $direction = ($filters['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
            $students = $query->with(['user' => fn ($q) => $q->withTrashed()->select('id', 'name_ar', 'name_en', 'username', 'status')])->select('student_profiles.*', 'fp.id as plan_id', 'fp.kind as plan_kind', 'fp.amount as plan_amount', 'fp.label as plan_label', 'fp.starts_on as plan_starts_on')->selectRaw('COALESCE(d.total,0) as due_total,COALESCE(p.total,0) as paid_total')->orderBy($column, $direction)->orderByDesc('student_profiles.id')->paginate(20)->withQueryString();
            $students->through(function ($row) {
                $due = Money::units((string) $row->due_total);
                $paid = Money::units((string) $row->paid_total);

                return ['id' => $row->id, 'name' => ['ar' => $row->user?->name_ar ?? '—', 'en' => $row->user?->name_en ?? '—'], 'username' => $row->user?->username, 'archived' => $row->trashed(), 'due' => Money::decimal($due), 'paid' => Money::decimal($paid), 'balance' => Money::decimal($due - $paid), 'status' => $due > 0 ? ($paid >= $due ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid')) : ($row->plan_id ? 'no_due' : 'unconfigured'), 'plan' => $row->plan_id ? ['id' => $row->plan_id, 'kind' => $row->plan_kind, 'amount' => $row->plan_amount, 'label' => $row->plan_label, 'starts_on' => $row->plan_starts_on] : null];
            });
        }

        return ['summary' => $summary, 'students' => $students, 'entries' => $history, 'categories' => $categories];
    }

    private function students(Tenant $tenant, string $end)
    {
        $dues = DB::table('student_fee_charges')->where('tenant_id', $tenant->id)->where('due_on', '<=', $end)->groupBy('student_profile_id')->selectRaw('student_profile_id,SUM(amount) as total');
        $paid = DB::table('finance_allocations as a')->join('finance_entries as e', fn ($j) => $j->on('e.tenant_id', '=', 'a.tenant_id')->on('e.id', '=', 'a.finance_entry_id'))->join('student_fee_charges as c', fn ($j) => $j->on('c.tenant_id', '=', 'a.tenant_id')->on('c.id', '=', 'a.student_fee_charge_id'))->where('a.tenant_id', $tenant->id)->where('c.due_on', '<=', $end)->where('e.paid_on', '<=', $end)->whereNull('e.voided_at')->groupBy('a.student_profile_id')->selectRaw('a.student_profile_id,SUM(a.amount) as total');

        return StudentProfile::withTrashed()->forTenant($tenant)->leftJoinSub($dues, 'd', fn ($j) => $j->on('d.student_profile_id', '=', 'student_profiles.id'))->leftJoinSub($paid, 'p', fn ($j) => $j->on('p.student_profile_id', '=', 'student_profiles.id'))->leftJoin('student_fee_plans as fp', fn ($j) => $j->on('fp.tenant_id', '=', 'student_profiles.tenant_id')->on('fp.student_profile_id', '=', 'student_profiles.id')->whereNull('fp.ended_on'));
    }

    public function charges(Tenant $tenant, int $student)
    {
        $paid = DB::table('finance_allocations as a')->join('finance_entries as e', fn ($j) => $j->on('e.tenant_id', '=', 'a.tenant_id')->on('e.id', '=', 'a.finance_entry_id'))->where('a.tenant_id', $tenant->id)->where('a.student_profile_id', $student)->whereNull('e.voided_at')->groupBy('student_fee_charge_id')->selectRaw('student_fee_charge_id,SUM(a.amount) as total');

        return StudentFeeCharge::forTenant($tenant)->where('student_profile_id', $student)->leftJoinSub($paid, 'p', fn ($j) => $j->on('p.student_fee_charge_id', '=', 'student_fee_charges.id'))->select('student_fee_charges.*')->selectRaw('COALESCE(p.total,0) as paid_total')->orderByDesc('due_on')->orderByDesc('student_fee_charges.id')->paginate(15)->through(fn ($r) => ['id' => $r->id, 'kind' => $r->kind, 'due_on' => $r->due_on->toDateString(), 'amount' => $r->amount, 'paid' => Money::decimal(Money::units((string) $r->paid_total)), 'revision' => $r->revision]);
    }
}
