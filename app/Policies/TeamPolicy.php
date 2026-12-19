<?php

namespace App\Policies;

use App\Enums\AccountRole;
use App\Enums\AccountStatus;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\User;

class TeamPolicy
{
    public function view(User|PlatformAdmin $actor, Tenant $tenant): bool
    {
        return app(AcademicPolicy::class)->inspect($actor, $tenant)
            && ($actor instanceof PlatformAdmin || ($actor->role === AccountRole::Owner && $tenant->team_enabled));
    }

    public function manage(User|PlatformAdmin $actor, Tenant $tenant): bool
    {
        return $this->view($actor, $tenant) && ! $tenant->trashed() && $tenant->status === AccountStatus::Active;
    }
}
