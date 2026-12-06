<?php

namespace App\Policies;

use App\Enums\AccountRole;
use App\Enums\AccountStatus;
use App\Models\PlatformAdmin;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Support\InstructorAccess;
use App\Support\TenantContext;
use Illuminate\Auth\Access\Response;

class StudentProfilePolicy
{
    public function viewAny(User|PlatformAdmin $user, Tenant $tenant): bool
    {
        if ($user instanceof PlatformAdmin) {
            return ! $user->trashed() && $user->status === AccountStatus::Active;
        }

        return ! $user->trashed() && $user->status === AccountStatus::Active && in_array($user->role, [AccountRole::Owner, AccountRole::Instructor], true)
            && $user->tenant_id === $tenant->id && app(TenantContext::class)->get()->id === $tenant->id
            && ! $tenant->trashed() && $tenant->status === AccountStatus::Active
            && ($user->role !== AccountRole::Instructor || $tenant->team_enabled);
    }

    public function create(User|PlatformAdmin $user, Tenant $tenant): bool
    {
        return $this->viewAny($user, $tenant) && ! $tenant->trashed() && $tenant->status === AccountStatus::Active;
    }

    public function update(User|PlatformAdmin $user, StudentProfile $student): bool
    {
        return $this->create($user, Tenant::withTrashed()->findOrFail($student->tenant_id)) && InstructorAccess::permits($user, $student);
    }

    public function view(User|PlatformAdmin $user, StudentProfile $student): Response
    {
        if ($this->viewAny($user, Tenant::withTrashed()->findOrFail($student->tenant_id)) && InstructorAccess::permits($user, $student)) {
            return Response::allow();
        }
        if ($user instanceof PlatformAdmin) {
            return Response::denyAsNotFound();
        }
        $allowed = ! $student->trashed() && $user->status === AccountStatus::Active && ! $user->trashed()
            && $user->tenant_id === $student->tenant_id && app(TenantContext::class)->get()->id === $student->tenant_id
            && app(TenantContext::class)->get()->status === AccountStatus::Active
            && ! app(TenantContext::class)->get()->trashed()
            && ($user->role === AccountRole::Owner || $student->user_id === $user->id);

        return $allowed ? Response::allow() : Response::denyAsNotFound();
    }
}
