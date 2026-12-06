<?php

namespace App\Policies;

use App\Enums\AccountRole;
use App\Enums\AccountStatus;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;

class TenantPolicy
{
    public function initialize(User|PlatformAdmin $admin): bool
    {
        return $admin instanceof PlatformAdmin && $admin->status === AccountStatus::Active && ! $admin->trashed();
    }

    public function manage(User $user, Tenant $tenant): bool
    {
        return $user->status === AccountStatus::Active && ! $user->trashed()
            && $user->role === AccountRole::Owner && $user->tenant_id === $tenant->id
            && app(TenantContext::class)->get()->id === $tenant->id && $tenant->status === AccountStatus::Active && ! $tenant->trashed();
    }

    public function inspect(PlatformAdmin $admin, Tenant $tenant): bool
    {
        return $admin->status === AccountStatus::Active && ! $admin->trashed();
    }

    public function create(User|PlatformAdmin $actor): bool
    {
        return $this->initialize($actor);
    }

    public function update(User|PlatformAdmin $actor, Tenant $tenant): bool
    {
        return $actor instanceof PlatformAdmin ? $this->initialize($actor) && ! $tenant->trashed() : $this->manage($actor, $tenant);
    }

    public function lifecycle(User|PlatformAdmin $actor, Tenant $tenant): bool
    {
        return $this->initialize($actor);
    }
}
