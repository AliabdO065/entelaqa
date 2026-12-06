<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TaskAssignment extends TenantModel
{
    protected function casts(): array
    {
        return [
            'assigned_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'status_changed_at' => 'immutable_datetime',
            'progress_revision' => 'integer',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'task_id');
    }

    public function studentProfile(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class, 'student_profile_id')->withTrashed();
    }

    public function changes(): HasMany
    {
        return $this->hasMany(TaskAssignmentChange::class);
    }

    public function submission(): HasOne
    {
        return $this->hasOne(TaskSubmission::class, 'task_assignment_id');
    }
}
