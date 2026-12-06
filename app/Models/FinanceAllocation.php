<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceAllocation extends TenantModel
{
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(FinanceEntry::class, 'finance_entry_id');
    }

    public function charge(): BelongsTo
    {
        return $this->belongsTo(StudentFeeCharge::class, 'student_fee_charge_id');
    }

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }
}
