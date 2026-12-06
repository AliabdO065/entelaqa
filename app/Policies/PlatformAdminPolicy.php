<?php

namespace App\Policies;

use App\Enums\AccountStatus;
use App\Models\PlatformAdmin;

class PlatformAdminPolicy
{
    public function viewAny(PlatformAdmin $admin): bool
    {
        return ! $admin->trashed() && $admin->status === AccountStatus::Active;
    }
}
