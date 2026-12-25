<?php

namespace App\Models;

/** Personal study data, private to its own student (see docs/STUDY_TOOLS.md). */
class StudySession extends TenantModel
{
    protected function casts(): array
    {
        return ['student_profile_id' => 'integer', 'minutes' => 'integer', 'studied_on' => 'immutable_date'];
    }
}
