<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommunityChallengeSubmission extends TenantModel
{
    protected function casts(): array
    {
        return ['revision' => 'integer', 'reviewed_at' => 'immutable_datetime'];
    }

    public function studentProfile(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class)->withTrashed();
    }
}
