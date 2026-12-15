<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class StudentReport extends TenantModel
{
    use SoftDeletes;

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['reported_on' => 'immutable_date', 'size' => 'integer'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class, 'student_profile_id')->withTrashed();
    }
}
