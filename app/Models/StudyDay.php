<?php

namespace App\Models;

/** Personal study data, private to its own student (see docs/STUDY_TOOLS.md). */
class StudyDay extends TenantModel
{
    protected function casts(): array
    {
        return ['student_profile_id' => 'integer', 'day' => 'immutable_date'];
    }
}
