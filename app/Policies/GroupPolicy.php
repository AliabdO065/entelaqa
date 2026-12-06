<?php

namespace App\Policies;

use App\Models\Group;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\User;
use App\Support\InstructorAccess;
use Illuminate\Auth\Access\Response;

class GroupPolicy
{
    public function view(User|PlatformAdmin $actor, Group $group): Response
    {
        $tenant = Tenant::withTrashed()->findOrFail($group->tenant_id);
        $access = app(AcademicPolicy::class);
        $allowed = ($access->manage($actor, $tenant) && InstructorAccess::permits($actor, $group)) || ($actor instanceof PlatformAdmin && $access->inspect($actor, $tenant));
        if (! $allowed && $actor instanceof User && $access->inspect($actor, $tenant) && ! $group->trashed() && $group->status === 'active') {
            $allowed = $group->enrollments()->forTenant($tenant)->whereNull('left_at')->whereHas('studentProfile', fn ($q) => $q->where('user_id', $actor->id))->exists();
        }

        return $allowed ? Response::allow() : Response::denyAsNotFound();
    }
}
