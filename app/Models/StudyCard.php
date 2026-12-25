<?php

namespace App\Models;

/** Personal study data, private to its own student (see docs/STUDY_TOOLS.md). */
class StudyCard extends TenantModel
{
    protected function casts(): array
    {
        return ['student_profile_id' => 'integer', 'box' => 'integer', 'reviews' => 'integer', 'due_on' => 'immutable_date', 'reviewed_at' => 'immutable_datetime'];
    }
}
