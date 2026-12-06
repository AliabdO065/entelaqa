<?php

namespace App\Policies;

use App\Enums\AccountRole;
use App\Enums\AccountStatus;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;

class FinancePolicy
{
    public function view(User|PlatformAdmin $actor, ?Tenant $tenant = null): bool
    {
        if ($actor->trashed() || $actor->status !== AccountStatus::Active) {
            return false;
        }
        if ($actor instanceof PlatformAdmin) {
            return true;
        }

        return $tenant && $actor->role === AccountRole::Owner && $actor->tenant_id === $tenant->id
            && app(TenantContext::class)->get()->id === $tenant->id && ! $tenant->trashed() && $tenant->status === AccountStatus::Active;
    }

    public function manage(User|PlatformAdmin $actor, ?Tenant $tenant = null): bool
    {
        return $this->view($actor, $tenant) && (! $tenant || (! $tenant->trashed() && $tenant->status === AccountStatus::Active));
    }
}
