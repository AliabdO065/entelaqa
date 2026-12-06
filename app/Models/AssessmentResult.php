<?php

namespace App\Models;

use App\Enums\AssessmentMode;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssessmentResult extends TenantModel
{
    protected function casts(): array
    {
        return [
            'assessment_mode' => AssessmentMode::class,
            'mark' => 'decimal:2',
            'graded_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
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

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(AssessmentAttempt::class, 'assessment_attempt_id');
    }

    public function gradedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'graded_by_user_id');
    }

    public function gradedByAdmin(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'graded_by_admin_id');
    }
}
