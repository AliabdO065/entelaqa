<?php

namespace App\Models;

/** Personal study data, private to its own student (see docs/STUDY_TOOLS.md). */
class StudyItem extends TenantModel
{
    protected function casts(): array
    {
        return ['student_profile_id' => 'integer', 'due_on' => 'immutable_date', 'done_at' => 'immutable_datetime'];
    }
}
