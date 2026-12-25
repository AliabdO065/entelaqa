<?php

namespace App\Models;

/** Personal study data, private to its own student (see docs/STUDY_TOOLS.md). */
class StudyNote extends TenantModel
{
    protected function casts(): array
    {
        return ['student_profile_id' => 'integer', 'revision' => 'integer'];
    }
}
