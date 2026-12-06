<?php

namespace App\Models;

use App\Enums\AttemptStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AssessmentAttempt extends TenantModel
{
    protected function casts(): array
    {
        return [
            'status' => AttemptStatus::class,
            'attempt_number' => 'integer',
            'save_revision' => 'integer',
            'started_at' => 'immutable_datetime',
            'deadline_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'graded_at' => 'immutable_datetime',
        ];
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class, 'assessment_id');
    }

    public function studentProfile(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class, 'student_profile_id')->withTrashed();
    }

    public function result(): HasOne
    {
        return $this->hasOne(AssessmentResult::class, 'assessment_attempt_id');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(AttemptAnswer::class, 'assessment_attempt_id');
    }
}
