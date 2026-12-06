<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentFeePlan extends TenantModel
{
    protected $hidden = ['active_student_key', 'request_key', 'request_hash'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'starts_on' => 'immutable_date', 'ended_on' => 'immutable_date', 'ended_at' => 'immutable_datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class, 'student_profile_id');
    }

    public function charges(): HasMany
    {
        return $this->hasMany(StudentFeeCharge::class);
    }
}
