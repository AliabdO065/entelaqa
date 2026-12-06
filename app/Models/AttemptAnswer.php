<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttemptAnswer extends TenantModel
{
    protected $hidden = ['answer_text', 'awarded_mark', 'feedback'];

    protected function casts(): array
    {
        return [
            'awarded_mark' => 'decimal:2',
            'revision' => 'integer',
            'saved_at' => 'immutable_datetime',
            'graded_at' => 'immutable_datetime',
        ];
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class, 'assessment_id');
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(AssessmentAttempt::class, 'assessment_attempt_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class, 'question_id');
    }

    public function selectedOption(): BelongsTo
    {
        return $this->belongsTo(QuestionOption::class, 'question_option_id');
    }
}
