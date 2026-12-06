<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentCard extends TenantModel
{
    protected $hidden = ['active_student_key'];

    protected function casts(): array
    {
        return ['revoked_at' => 'immutable_datetime'];
    }

    public function studentProfile(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class)->withTrashed();
    }
}
