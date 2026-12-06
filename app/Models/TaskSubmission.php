<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskSubmission extends TenantModel
{
    protected $hidden = ['body', 'feedback'];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
            'revision' => 'integer',
        ];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(TaskAssignment::class, 'task_assignment_id');
    }

    public function reviewedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    public function reviewedByAdmin(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'reviewed_by_admin_id');
    }
}
