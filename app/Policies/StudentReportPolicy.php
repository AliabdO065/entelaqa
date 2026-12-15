<?php

namespace App\Policies;

use App\Enums\AccountRole;
use App\Models\PlatformAdmin;
use App\Models\StudentReport;
use App\Models\User;
use App\Support\InstructorAccess;

class StudentReportPolicy extends AcademicPolicy
{
    public function view(User|PlatformAdmin $actor, StudentReport $report): bool
    {
        if (! $this->inspect($actor, $report->tenant)) {
            return false;
        }
        if (InstructorAccess::staff($actor)) {
            return InstructorAccess::permits($actor, $report);
        }

        return $actor->role === AccountRole::Student && ! $report->trashed() && $report->student && ! $report->student->trashed() && $report->student->user_id === $actor->id;
    }
}
