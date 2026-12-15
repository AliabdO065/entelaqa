<?php

namespace App\Actions;

use App\Models\ActivityLog;
use App\Models\FinanceEntry;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\SalaryPolicy;
use App\Support\Money;
use App\Support\SalaryCalculator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class ManageInstructorSalary
{
    public function run(User|PlatformAdmin $actor, Tenant $tenant, string $op, array $data): void
    {
        abort_unless(in_array($op, ['plan', 'pay'], true), 404);
        DB::transaction(function () use ($actor, $tenant, $op, $data) {
            $calculator = app(SalaryCalculator::class);
            $version = $actor->auth_version;
            $tenant = Tenant::withTrashed()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $actor = $actor->fresh();
            abort_unless($actor && $actor->auth_version === $version, 403);
            Gate::forUser($actor)->authorize('manage', [SalaryPolicy::class, $tenant]);
            $teacher = User::withTrashed()->where('tenant_id', $tenant->id)->where('role', 'instructor')->whereKey((int) $data['teacher_id'])->firstOrFail();
            $month = $data['month'];
            if ($op === 'plan') {
                $old = DB::table('instructor_salary_plans')->where('tenant_id', $tenant->id)->where('teacher_id', $teacher->id)->where('effective_month', $month.'-01')->first();
                abort_if(($old?->revision ?? 0) !== (int) $data['expected_revision'], 409, __('operations.conflict'));
                abort_if(DB::table('instructor_salary_statements')->where('tenant_id', $tenant->id)->where('teacher_id', $teacher->id)->where('month', '>=', $month.'-01')->exists(), 422, __('operations.finalized'));
                $values = ['basis' => $data['basis'], 'rate' => Money::decimal(Money::units((string) $data['rate'])), 'revision' => ($old?->revision ?? 0) + 1, 'updated_at' => now()];
                if ($old) {
                    DB::table('instructor_salary_plans')->where('id', $old->id)->where('tenant_id', $tenant->id)->update($values);
                } else {
                    DB::table('instructor_salary_plans')->insert([...$values, 'tenant_id' => $tenant->id, 'teacher_id' => $teacher->id, 'teacher_role' => 'instructor', 'effective_month' => $month.'-01', 'created_at' => now()]);
                }
            } else {
                $prior = DB::table('instructor_salary_statements')->where('tenant_id', $tenant->id)->where('teacher_id', $teacher->id)->where('month', $month.'-01')->first();
                if ($prior) {
                    abort_unless(hash_equals($prior->request_key, $data['request_key']), 409, __('operations.finalized'));

                    return;
                }
                abort_unless($month < now($tenant->timezone)->format('Y-m'), 422, __('operations.open_month'));
                $quote = $calculator->quote($tenant, $teacher, $month);
                abort_unless($quote && hash_equals($quote['quote'], $data['quote']), 409, __('operations.conflict'));
                abort_unless(Money::units($quote['amount']) > 0, 422, __('operations.zero_salary'));
                $requestKey = $data['request_key'];
                abort_if(DB::table('instructor_salary_statements')->where('tenant_id', $tenant->id)->where('request_key', $requestKey)->exists(), 409, __('operations.conflict'));
                app(ManageFinance::class)->run($actor, $tenant, 'expense', ['amount' => $quote['amount'], 'paid_on' => now($tenant->timezone)->toDateString(), 'category' => 'salaries', 'description' => __('operations.salary_description', ['month' => $month]), 'request_key' => $requestKey]);
                $entry = FinanceEntry::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('request_key', $requestKey)->firstOrFail();
                $id = DB::table('instructor_salary_statements')->insertGetId(['tenant_id' => $tenant->id, 'teacher_id' => $teacher->id, 'plan_id' => $quote['plan_id'], 'month' => $month.'-01', 'basis' => $quote['basis'], 'rate' => $quote['rate'], 'units' => $quote['units'], 'basis_amount' => $quote['basis_amount'], 'amount' => $quote['amount'], 'finance_entry_id' => $entry->id, 'request_key' => $requestKey, 'created_at' => now(), 'updated_at' => now()]);
                foreach (array_chunk($quote['sources'], 500) as $chunk) {
                    DB::table('instructor_salary_sources')->insert(array_map(fn ($source) => ['tenant_id' => $tenant->id, 'statement_id' => $id, ...$source, 'created_at' => now(), 'updated_at' => now()], $chunk));
                }
            }
            (new ActivityLog)->forceFill(['tenant_id' => $tenant->id, 'action' => 'salary.'.$op, 'subject_type' => 'instructor_salary', 'subject_id' => $teacher->id, 'occurred_at' => now(), $actor instanceof PlatformAdmin ? 'actor_admin_id' : 'actor_user_id' => $actor->id])->save();
        });

    }
}
