<?php

namespace App\Actions;

use App\Models\ActivityLog;
use App\Models\FinanceAllocation;
use App\Models\FinanceEntry;
use App\Models\PlatformActivityLog;
use App\Models\PlatformAdmin;
use App\Models\PlatformFinanceEntry;
use App\Models\StudentFeeCharge;
use App\Models\StudentFeePlan;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\FinancePolicy;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ManageFinance
{
    public function run(User|PlatformAdmin $actor, ?Tenant $tenant, string $operation, array $data, ?int $id = null): void
    {
        $work = function () use ($actor, $tenant, $operation, $data, $id) {
            $version = $actor->auth_version;
            if ($tenant) {
                $tenant = Tenant::withTrashed()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            }
            $actor = $actor instanceof PlatformAdmin ? PlatformAdmin::whereKey($actor->id)->lockForUpdate()->firstOrFail() : $actor->fresh();
            abort_unless($actor && $actor->auth_version === $version, 403);
            Gate::forUser($actor)->authorize('manage', [FinancePolicy::class, $tenant]);
            $today = now($tenant?->timezone ?? 'Africa/Cairo')->toDateString();
            if ($operation === 'stop') {
                abort_unless($tenant, 404);
                $student = StudentProfile::withTrashed()->forTenant($tenant)->whereNull('purged_at')->whereKey($data['student_id'])->firstOrFail();
                $expected = StudentFeePlan::forTenant($tenant)->where('student_profile_id', $student->id)->whereKey($data['expected_plan_id'])->firstOrFail();
                $current = StudentFeePlan::forTenant($tenant)->where('student_profile_id', $student->id)->whereNull('ended_on')->first();
                if (! $current) {
                    return;
                }
                abort_if($current->id !== $expected->id, 409, __('finance.conflict'));
                app(AccrueStudentFees::class)->stop($tenant, $student->id);
                $this->audit($actor, $tenant, 'finance.stop', $student->id, ['reason_encrypted' => Crypt::encryptString($data['reason'])]);
            } elseif ($operation === 'plan') {
                abort_unless($tenant, 404);
                $students = StudentProfile::forTenant($tenant)->whereIn('id', $data['student_ids'])->whereHas('user', fn ($q) => $q->where('status', 'active'))->orderBy('id')->get();
                $this->ensure($students->count() === count($data['student_ids']), 'student');
                $ids = array_map('intval', $data['student_ids']);
                sort($ids);
                $hash = hash('sha256', json_encode([$ids, $data['kind'], Money::decimal(Money::units($data['amount'])), $data['starts_on'], $data['label'] ?? null], JSON_UNESCAPED_UNICODE));
                $prior = StudentFeePlan::forTenant($tenant)->where('request_key', $data['request_key'])->value('request_hash');
                if ($prior) {
                    $this->ensure(hash_equals($prior, $hash), 'retry');
                }
                foreach ($students as $student) {
                    $retry = StudentFeePlan::forTenant($tenant)->where('student_profile_id', $student->id)->where('request_key', $data['request_key'])->first();
                    if ($retry) {
                        $this->ensure(hash_equals($retry->request_hash, $hash), 'retry');

                        continue;
                    }
                    $old = StudentFeePlan::forTenant($tenant)->where('student_profile_id', $student->id)->whereNull('ended_on')->lockForUpdate()->first();
                    abort_unless(array_key_exists($student->id, $data['expected_plans']) && (int) ($old?->id ?? 0) === (int) ($data['expected_plans'][$student->id] ?? 0), 409, __('finance.conflict'));
                    if ($old) {
                        $this->ensure($data['starts_on'] === $today, 'change_date');
                        app(AccrueStudentFees::class)->plan($tenant, $old);
                        $old->forceFill(['ended_on' => $today, 'ended_at' => now()])->save();
                    }
                    $plan = (new StudentFeePlan)->forceFill(['tenant_id' => $tenant->id, 'student_profile_id' => $student->id, 'kind' => $data['kind'], 'amount' => $data['amount'], 'starts_on' => $data['starts_on'], 'label' => $data['label'] ?? null, 'request_key' => $data['request_key'], 'request_hash' => $hash]);
                    $plan->save();
                    app(AccrueStudentFees::class)->plan($tenant, $plan);
                    $this->audit($actor, $tenant, 'finance.plan', $plan->id);
                }
            } elseif ($operation === 'adjust') {
                abort_unless($tenant, 404);
                $charge = StudentFeeCharge::forTenant($tenant)->whereKey($id)->lockForUpdate()->firstOrFail();
                abort_if($charge->revision !== (int) $data['expected_revision'], 409, __('finance.conflict'));
                $paid = $this->allocated($tenant->id, $charge->id);
                $amount = Money::units($data['amount']);
                $this->ensure($amount >= $paid, 'below_paid');
                $previous = $charge->amount;
                $charge->forceFill(['amount' => Money::decimal($amount), 'revision' => $charge->revision + 1])->save();
                $this->audit($actor, $tenant, 'finance.adjust', $charge->id, ['previous' => $previous, 'amount' => $charge->amount, 'reason_encrypted' => Crypt::encryptString($data['reason'])]);
            } elseif ($operation === 'void') {
                $entry = $tenant ? FinanceEntry::forTenant($tenant)->whereKey($id)->lockForUpdate()->firstOrFail() : PlatformFinanceEntry::whereKey($id)->lockForUpdate()->firstOrFail();
                if ($entry->voided_at) {
                    return;
                }
                $entry->forceFill(['voided_at' => now(), 'void_reason' => $data['reason']])->save();
                $this->audit($actor, $tenant, 'finance.void', $entry->id);
            } else {
                $this->ensure(in_array($operation, ['receipt', 'expense'], true), 'invalid');
                $payload = ['kind' => $operation, 'student_id' => $tenant && $operation === 'receipt' ? (int) $data['student_id'] : null, 'amount' => Money::decimal(Money::units($data['amount'])), 'paid_on' => $data['paid_on'], 'category' => $operation === 'receipt' ? ($tenant ? 'student_fee' : 'platform_income') : $data['category'], 'description' => $data['description'] ?? null];
                $hash = hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE));
                $existing = $tenant ? FinanceEntry::forTenant($tenant)->where('request_key', $data['request_key'])->first() : PlatformFinanceEntry::where('request_key', $data['request_key'])->first();
                if ($existing) {
                    $this->ensure(hash_equals($existing->request_hash, $hash), 'retry');

                    return;
                }
                $charges = collect();
                $remaining = Money::units($payload['amount']);
                if ($tenant && $operation === 'receipt') {
                    $student = StudentProfile::withTrashed()->forTenant($tenant)->whereNull('purged_at')->whereKey($data['student_id'])->firstOrFail();
                    foreach (StudentFeePlan::forTenant($tenant)->where('student_profile_id', $student->id)->with('student.user')->orderBy('id')->get() as $plan) {
                        app(AccrueStudentFees::class)->plan($tenant, $plan);
                    }
                    $charges = StudentFeeCharge::forTenant($tenant)->where('student_profile_id', $student->id)->where('due_on', '<=', $data['paid_on'])->orderBy('due_on')->orderBy('id')->lockForUpdate()->get();
                    $paid = DB::table('finance_allocations as a')->join('finance_entries as e', fn ($j) => $j->on('e.tenant_id', '=', 'a.tenant_id')->on('e.id', '=', 'a.finance_entry_id'))->where('a.tenant_id', $tenant->id)->where('a.student_profile_id', $student->id)->whereNull('e.voided_at')->groupBy('a.student_fee_charge_id')->selectRaw('a.student_fee_charge_id, SUM(a.amount) as total')->pluck('total', 'a.student_fee_charge_id');
                    $available = 0;
                    foreach ($charges as $charge) {
                        $charge->setAttribute('unpaid_units', Money::units($charge->amount) - Money::units((string) ($paid[$charge->id] ?? '0')));
                        $available += $charge->getAttribute('unpaid_units');
                    }
                    $this->ensure($remaining <= $available, 'overpayment');
                }
                $entry = $tenant ? new FinanceEntry : new PlatformFinanceEntry;
                $entry->forceFill(['kind' => $payload['kind'], 'amount' => $payload['amount'], 'paid_on' => $payload['paid_on'], 'category' => $payload['category'], 'description' => $payload['description'], 'request_key' => $data['request_key'], 'request_hash' => $hash,
                    ...($tenant ? ['tenant_id' => $tenant->id, 'student_profile_id' => $payload['student_id'], 'created_by_user_id' => $actor instanceof User ? $actor->id : null, 'created_by_admin_id' => $actor instanceof PlatformAdmin ? $actor->id : null] : ['created_by_admin_id' => $actor->id])])->save();
                foreach ($charges as $charge) {
                    $part = min($remaining, $charge->getAttribute('unpaid_units'));
                    if ($part > 0) {
                        (new FinanceAllocation)->forceFill(['tenant_id' => $tenant->id, 'student_profile_id' => $charge->student_profile_id, 'finance_entry_id' => $entry->id, 'student_fee_charge_id' => $charge->id, 'amount' => Money::decimal($part)])->save();
                        $remaining -= $part;
                    }if (! $remaining) {
                        break;
                    }
                }
                $this->audit($actor, $tenant, 'finance.'.$operation, $entry->id);
            }
        };
        for ($attempt = 0; $attempt < 2; $attempt++) {
            try {
                DB::transaction($work, 3);

                return;
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt === 1) {
                    throw $exception;
                }
            }
        }
    }

    private function allocated(int $tenant, int $charge): int
    {
        return Money::units((string) DB::table('finance_allocations as a')->join('finance_entries as e', fn ($j) => $j->on('e.tenant_id', '=', 'a.tenant_id')->on('e.id', '=', 'a.finance_entry_id'))->where('a.tenant_id', $tenant)->where('a.student_fee_charge_id', $charge)->whereNull('e.voided_at')->sum('a.amount'));
    }

    private function ensure(bool $condition, string $key): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['finance' => __('finance.'.$key)]);
        }
    }

    private function audit(User|PlatformAdmin $actor, ?Tenant $tenant, string $action, int $id, array $metadata = []): void
    {
        $row = $tenant ? new ActivityLog : new PlatformActivityLog;
        $row->forceFill(['action' => $action, 'subject_type' => 'finance', 'subject_id' => $id, 'occurred_at' => now(), 'metadata' => $metadata, 'actor_admin_id' => $actor instanceof PlatformAdmin ? $actor->id : null, ...($tenant ? ['tenant_id' => $tenant->id, 'actor_user_id' => $actor instanceof User ? $actor->id : null] : [])])->save();
    }
}
