<?php

namespace App\Policies;

use App\Enums\AccountRole;
use App\Enums\AccountStatus;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;

class AcademicPolicy
{
    public function inspect(User|PlatformAdmin $actor, Tenant $tenant): bool
    {
        if (($actor instanceof User && $actor->role === AccountRole::Instructor && ! $tenant->team_enabled) || $actor->trashed() || $actor->status !== AccountStatus::Active) {
            return false;
        }

        return $actor instanceof PlatformAdmin || ($actor->tenant_id === $tenant->id && app(TenantContext::class)->get()->id === $tenant->id && ! $tenant->trashed() && $tenant->status === AccountStatus::Active);
    }

    public function manage(User|PlatformAdmin $actor, Tenant $tenant): bool
    {
        return $this->inspect($actor, $tenant) && ! $tenant->trashed() && $tenant->status === AccountStatus::Active
            && ($actor instanceof PlatformAdmin || in_array($actor->role, [AccountRole::Owner, AccountRole::Instructor], true));
    }
}
