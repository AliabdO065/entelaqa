<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentSlug extends TenantModel
{
    protected $guarded = ['id'];

    public function studentProfile(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class)->withTrashed();
    }
}
