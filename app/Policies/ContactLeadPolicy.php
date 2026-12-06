<?php

namespace App\Policies;

use App\Models\ContactLead;
use App\Models\PlatformAdmin;
use App\Models\PlatformContactLead;
use App\Models\Tenant;
use App\Models\User;

class ContactLeadPolicy
{
    public function viewAny(User|PlatformAdmin $actor, ?Tenant $tenant = null): bool
    {
        return $tenant ? app(AcademicPolicy::class)->inspect($actor, $tenant) && ($actor instanceof PlatformAdmin || $actor->role->value === 'owner')
            : $actor instanceof PlatformAdmin && ! $actor->trashed() && $actor->status->value === 'active';
    }

    public function update(User|PlatformAdmin $actor, ContactLead|PlatformContactLead $lead): bool
    {
        return $lead instanceof PlatformContactLead ? $this->viewAny($actor) : app(AcademicPolicy::class)->manage($actor, Tenant::withTrashed()->findOrFail($lead->tenant_id));
    }
}
