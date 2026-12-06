<?php

namespace App\Models;

use App\Enums\AssessmentMode;
use App\Enums\AssessmentStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Assessment extends TenantModel
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'mode' => AssessmentMode::class,
            'status' => AssessmentStatus::class,
            'maximum_mark' => 'decimal:2',
            'version' => 'integer',
            'allowed_attempts' => 'integer',
            'edit_revision' => 'integer',
            'duration_minutes' => 'integer',
            'assessed_on' => 'immutable_date',
            'opens_at' => 'immutable_datetime',
            'closes_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'results_published_at' => 'immutable_datetime',
            'answers_published_at' => 'immutable_datetime',
        ];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'group_id')->withTrashed();
    }

    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(Assessment::class, 'supersedes_assessment_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(Assessment::class, 'supersedes_assessment_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class, 'assessment_id');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(AssessmentRecipient::class, 'assessment_id');
    }

    public function assignedGroups(): HasMany
    {
        return $this->hasMany(AssessmentGroup::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(AssessmentAttempt::class, 'assessment_id');
    }

    public function results(): HasMany
    {
        return $this->hasMany(AssessmentResult::class, 'assessment_id');
    }
}
