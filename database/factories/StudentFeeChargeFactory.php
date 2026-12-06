<?php

namespace Database\Factories;

use App\Models\ClassSession;
use App\Models\StudentFeeCharge;
use App\Models\StudentFeePlan;
use App\Models\Tenant;

class StudentFeeChargeFactory extends TenantOwnedFactory
{
    protected $model = StudentFeeCharge::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'student_fee_plan_id' => fn (array $a) => StudentFeePlan::factory()->forTenant($a['tenant_id'])->create()->id,
            'student_profile_id' => fn (array $a) => StudentFeePlan::forTenant($a['tenant_id'])->findOrFail($a['student_fee_plan_id'])->student_profile_id,
            'kind' => fn (array $a) => StudentFeePlan::forTenant($a['tenant_id'])->findOrFail($a['student_fee_plan_id'])->kind,
            'class_session_id' => fn (array $a) => $a['kind'] === 'session' ? ClassSession::factory()->forTenant($a['tenant_id'])->create()->id : null,
            'due_on' => fn (array $a) => StudentFeePlan::forTenant($a['tenant_id'])->findOrFail($a['student_fee_plan_id'])->starts_on->toDateString(),
            'source_key' => fn (array $a) => match ($a['kind']) {
                'monthly' => 'm:'.substr($a['due_on'], 0, 7),'course' => 'c:'.$a['student_fee_plan_id'],default => 's:'.$a['class_session_id']
            },
            'amount' => fn (array $a) => StudentFeePlan::forTenant($a['tenant_id'])->findOrFail($a['student_fee_plan_id'])->amount];
    }
}
