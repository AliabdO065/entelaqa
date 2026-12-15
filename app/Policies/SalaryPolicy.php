<?php

namespace App\Policies;

use App\Enums\AccountRole;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\User;

class SalaryPolicy extends AcademicPolicy
{
    public function read(User|PlatformAdmin $actor, Tenant $tenant): bool
    {
        return $this->inspect($actor, $tenant) && ($actor instanceof PlatformAdmin || in_array($actor->role, [AccountRole::Owner, AccountRole::Instructor], true));
    }

    public function manage(User|PlatformAdmin $actor, Tenant $tenant): bool
    {
        return $this->inspect($actor, $tenant) && ! $tenant->trashed() && $tenant->status->value === 'active' && ($actor instanceof PlatformAdmin || $actor->role === AccountRole::Owner);
    }
}
