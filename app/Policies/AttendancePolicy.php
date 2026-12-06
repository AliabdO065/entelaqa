<?php

namespace App\Policies;

use App\Models\ClassSession;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\User;
use App\Support\InstructorAccess;

class AttendancePolicy
{
    public function view(User|PlatformAdmin $actor, ClassSession $session): bool
    {
        $tenant = Tenant::withTrashed()->findOrFail($session->tenant_id);

        return $actor instanceof PlatformAdmin ? app(AcademicPolicy::class)->inspect($actor, $tenant) : app(AcademicPolicy::class)->manage($actor, $tenant) && InstructorAccess::permits($actor, $session);
    }

    public function manage(User|PlatformAdmin $actor, ClassSession $session): bool
    {
        return app(AcademicPolicy::class)->manage($actor, Tenant::withTrashed()->findOrFail($session->tenant_id)) && InstructorAccess::permits($actor, $session);
    }
}
