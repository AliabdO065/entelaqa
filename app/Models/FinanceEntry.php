<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinanceEntry extends TenantModel
{
    protected $hidden = ['request_hash', 'request_key'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_on' => 'immutable_date', 'voided_at' => 'immutable_datetime', 'description' => 'encrypted', 'void_reason' => 'encrypted'];
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(FinanceAllocation::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class, 'student_profile_id')->withTrashed();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id')->withTrashed();
    }

    public function administrator(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'created_by_admin_id')->withTrashed();
    }
}
