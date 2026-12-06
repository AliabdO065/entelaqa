<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentFeeCharge extends TenantModel
{
    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'due_on' => 'immutable_date', 'revision' => 'integer'];
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(FinanceAllocation::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(StudentFeePlan::class, 'student_fee_plan_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class, 'student_profile_id')->withTrashed();
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class, 'class_session_id');
    }
}
