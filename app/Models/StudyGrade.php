<?php

namespace App\Models;

/** Personal study data, private to its own student (see docs/STUDY_TOOLS.md). */
class StudyGrade extends TenantModel
{
    protected function casts(): array
    {
        return ['student_profile_id' => 'integer', 'score' => 'decimal:2', 'max_score' => 'decimal:2', 'taken_on' => 'immutable_date'];
    }
}
