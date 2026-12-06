<?php

namespace Database\Factories;

use App\Models\FinanceAllocation;
use App\Models\FinanceEntry;
use App\Models\StudentFeeCharge;
use App\Models\Tenant;

class FinanceAllocationFactory extends TenantOwnedFactory
{
    protected $model = FinanceAllocation::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'student_fee_charge_id' => fn (array $a) => StudentFeeCharge::factory()->forTenant($a['tenant_id'])->create()->id,
            'student_profile_id' => fn (array $a) => StudentFeeCharge::forTenant($a['tenant_id'])->findOrFail($a['student_fee_charge_id'])->student_profile_id,
            'amount' => fn (array $a) => StudentFeeCharge::forTenant($a['tenant_id'])->findOrFail($a['student_fee_charge_id'])->amount,
            'finance_entry_id' => fn (array $a) => FinanceEntry::factory()->forTenant($a['tenant_id'])->receipt($a['student_profile_id'])->create(['amount' => $a['amount']])->id];
    }
}
