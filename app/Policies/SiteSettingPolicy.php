<?php

namespace App\Policies;

use App\Models\PlatformAdmin;
use App\Models\User;

class SiteSettingPolicy
{
    public function update(User|PlatformAdmin $actor): bool
    {
        return $actor instanceof PlatformAdmin && ! $actor->trashed() && $actor->status->value === 'active';
    }
}
