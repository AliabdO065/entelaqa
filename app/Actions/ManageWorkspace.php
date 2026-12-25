<?php

namespace App\Actions;

use App\Models\ActivityLog;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\User;
use App\Support\AccountPasswords;
use App\Support\StudyTools;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ManageWorkspace
{
    public function save(User|PlatformAdmin $actor, array $data, ?Tenant $tenant = null, ?UploadedFile $avatar = null): array
    {
        Gate::forUser($actor)->authorize($tenant ? 'update' : 'create', $tenant ?? Tenant::class);
        $secret = $tenant ? null : AccountPasswords::generate();
        $newFile = null;
        $oldFile = null;
        try {
            $workspace = DB::transaction(function () use ($actor, $data, $tenant, $secret, $avatar, &$newFile, &$oldFile): Tenant {
                $target = $tenant ? Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail() : new Tenant;
                $actor = $actor->fresh();
                Gate::forUser($actor)->authorize($tenant ? 'update' : 'create', $tenant ? $target : Tenant::class);
                $profile = Arr::only($data, ['name_ar', 'name_en', 'bio_ar', 'bio_en', 'headline_ar', 'headline_en', 'introduction_ar', 'introduction_en', 'experience_ar', 'experience_en', 'specializations', 'public_grade_levels', 'public_contact_phone', 'public_contact_email', 'public_address_ar', 'public_address_en', 'brand_color', 'default_appearance']);
                $target->fill($profile);
                $target->published_at = $data['published'] ? ($target->published_at ?? now()) : null;
                $revoke = false;
                if ($actor instanceof PlatformAdmin) {
                    $revoke = $tenant && $target->status->value !== $data['status'];
                    if ($tenant && $target->slug !== $data['slug']) {
                        $target->slugs()->create(['slug' => $data['slug']]);
                    }
                    if (array_key_exists('team_enabled', $data) && (bool) $target->team_enabled !== (bool) $data['team_enabled']) {
                        User::withTrashed()->where('tenant_id', $target->id)->where('role', 'instructor')->increment('auth_version');
                    }
                    $target->team_enabled = $data['team_enabled'] ?? ($tenant ? $target->team_enabled : false);
                    $target->community_enabled = $data['community_enabled'] ?? ($tenant ? $target->community_enabled : false);
                    if (array_key_exists('study_tools', $data)) {
                        $target->study_tools = StudyTools::normalize($data['study_tools']);
                    }
                    $target->slug = $data['slug'];
                    $target->status = $data['status'];
                }
                $oldFile = $target->avatar_path;
                $target->save();
                if ($avatar) {
                    $newFile = $avatar->store('tenant-avatars/'.$target->id, 'local');
                    if (! $newFile) {
                        throw new \RuntimeException('Avatar storage failed.');
                    }
                    $target->avatar_path = $newFile;
                } elseif ($data['remove_avatar'] ?? false) {
                    $target->avatar_path = null;
                }
                $target->save();
                if ($actor instanceof PlatformAdmin) {
                    $owner = $tenant ? $target->owner()->lockForUpdate()->firstOrFail() : (new User)->forceFill(['tenant_id' => $target->id, 'role' => 'owner', 'password' => $secret, 'must_change_password' => true]);
                    $username = filled($data['username'] ?? null) ? $data['username'] : $owner->username;
                    $credentialsChanged = $tenant && ($owner->mobile !== ($data['mobile'] ?? null) || $owner->status->value !== $data['owner_status'] || $username !== $owner->username);
                    $owner->forceFill(['username' => $username]);
                    $owner->forceFill(['name_ar' => $data['owner_name_ar'], 'name_en' => $data['owner_name_en'], 'mobile' => $data['mobile'] ?? null, 'email' => $data['email'] ?? null, 'status' => $data['owner_status']]);
                    if ($credentialsChanged && ! $revoke) {
                        $owner->auth_version++;
                    }
                    $owner->save();
                    if ($target->status->value !== 'active' || $owner->status->value !== 'active') {
                        app(AccrueStudentFees::class)->stop($target);
                    }
                    if ($revoke) {
                        $target->users()->withTrashed()->update(['auth_version' => DB::raw('auth_version + 1'), 'remember_token' => null]);
                    }
                }
                $this->audit($actor, $target, $tenant ? 'workspace.updated' : 'workspace.created');

                return $target;
            });
        } catch (\Throwable $exception) {
            if ($newFile) {
                Storage::disk('local')->delete($newFile);
            }
            if ($exception instanceof QueryException && ($exception->errorInfo[1] ?? null) === 1062) {
                if (str_contains($exception->errorInfo[2] ?? '', 'users_tenant_id_username_unique')) {
                    throw ValidationException::withMessages(['username' => __('identity.username_taken')]);
                }
                if (str_contains($exception->errorInfo[2] ?? '', 'users_tenant_id_mobile_unique')) {
                    throw ValidationException::withMessages(['mobile' => __('workspace.duplicate_phone')]);
                }
                throw ValidationException::withMessages(['slug' => __('workspace.duplicate_slug')]);
            }
            throw $exception;
        }
        if ($oldFile && $workspace->avatar_path !== $oldFile) {
            Storage::disk('local')->delete($oldFile);
        }

        return ['tenant' => $workspace, 'password' => $secret];
    }

    public function lifecycle(PlatformAdmin $actor, Tenant $tenant, string $action): void
    {
        Gate::forUser($actor)->authorize('lifecycle', $tenant);
        DB::transaction(function () use ($actor, $tenant, $action): void {
            $target = Tenant::withTrashed()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $actor = $actor->fresh();
            Gate::forUser($actor)->authorize('lifecycle', $target);
            if (($target->trashed() && $action !== 'restore') || (! $target->trashed() && $action === 'restore')) {
                throw ValidationException::withMessages(['action' => __('workspace.invalid')]);
            }
            $target->status = match ($action) {
                'suspend' => 'suspended', 'reactivate', 'restore' => 'active', 'archive' => 'archived'
            };
            if ($action === 'restore') {
                $target->restore();
            }
            $target->save();
            if (in_array($action, ['suspend', 'archive'], true)) {
                app(AccrueStudentFees::class)->stop($target);
            }
            if ($action === 'archive') {
                $target->delete();
            }
            $target->users()->withTrashed()->update(['auth_version' => DB::raw('auth_version + 1'), 'remember_token' => null]);
            $this->audit($actor, $target, 'workspace.'.$action);
        });
    }

    private function audit(User|PlatformAdmin $actor, Tenant $tenant, string $action): void
    {
        (new ActivityLog)->forceFill(['tenant_id' => $tenant->id, $actor instanceof PlatformAdmin ? 'actor_admin_id' : 'actor_user_id' => $actor->id,
            'action' => $action, 'subject_type' => 'tenant', 'subject_id' => $tenant->id, 'occurred_at' => now()])->save();
    }
}
