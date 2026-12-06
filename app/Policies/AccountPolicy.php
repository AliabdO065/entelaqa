<?php

namespace App\Policies;

use App\Enums\AccountStatus;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Support\TenantContext;

class AccountPolicy
{
    public function changePassword(User|PlatformAdmin $actor, User|PlatformAdmin $account): bool
    {
        return get_class($actor) === get_class($account) && $actor->id === $account->id
            && $actor->status === AccountStatus::Active && ! $actor->trashed()
            && (! $actor instanceof User || (app(TenantContext::class)->get()->id === $actor->tenant_id
                && app(TenantContext::class)->get()->status === AccountStatus::Active));
    }
}
