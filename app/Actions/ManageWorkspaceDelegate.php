<?php

namespace App\Actions;

use App\Enums\AccountRole;
use App\Enums\AccountStatus;
use App\Models\ActivityLog;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\User;
use App\Support\AccountPasswords;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ManageWorkspaceDelegate
{
    /** Generous safety bound; the owner asked for any practical number of managers. */
    public const LIMIT = 50;

    public function run(PlatformAdmin $operator, Tenant $tenant, string $operation, array $data, ?int $memberId = null): array
    {
        return DB::transaction(function () use ($operator, $tenant, $operation, $data, $memberId): array {
            $tenant = Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $actor = PlatformAdmin::whereKey($operator->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->auth_version === $operator->auth_version, 403);
            Gate::forUser($actor)->authorize('update', $tenant);
            $member = $memberId ? User::withTrashed()->forTenant($tenant)->where('workspace_delegate', true)->where('role', 'owner')->whereKey($memberId)->lockForUpdate()->firstOrFail() : null;
            if ($member) {
                abort_unless($member->auth_version === (int) $data['expected_version'], 409, __('team.conflict'));
            }
            $secret = null;
            if ($operation === 'store') {
                abort_if($memberId !== null, 404);
                if (User::forTenant($tenant)->where('workspace_delegate', true)->count() >= self::LIMIT) {
                    throw ValidationException::withMessages(['username' => __('delegate.limit', ['max' => self::LIMIT])]);
                }
                $secret = AccountPasswords::generate();
                $member = (new User)->forceFill(['tenant_id' => $tenant->id, 'role' => AccountRole::Owner, 'workspace_delegate' => true, 'password' => $secret, 'status' => AccountStatus::Active, 'must_change_password' => true]);
            } else {
                abort_unless($member, 404);
            }
            if (in_array($operation, ['store', 'update'], true)) {
                abort_if($member->trashed(), 404);
                $member->forceFill(['name_ar' => $data['name_ar'], 'name_en' => ($data['name_en'] ?? null) ?: $data['name_ar'], 'mobile' => $data['mobile'] ?? null, 'username' => $data['username']]);
            } elseif ($operation === 'reset') {
                abort_if($member->trashed(), 404);
                if (! Hash::check($data['current_password'], $actor->password)) {
                    throw ValidationException::withMessages(['current_password' => __('identity.current_password')]);
                }
                $secret = AccountPasswords::generate();
                $member->forceFill(['password' => $secret, 'must_change_password' => true, 'password_changed_at' => now()]);
            } elseif (in_array($operation, ['suspend', 'reactivate', 'archive'], true)) {
                abort_if($member->trashed(), 404);
                $member->status = match ($operation) {
                    'suspend' => AccountStatus::Suspended, 'archive' => AccountStatus::Archived, default => AccountStatus::Active,
                };
            } else {
                abort(404);
            }
            if ($member->exists) {
                $member->auth_version++;
            }
            $member->remember_token = null;
            $member->save();
            if ($operation === 'archive') {
                $member->delete();
            }
            (new ActivityLog)->forceFill(['tenant_id' => $tenant->id, 'actor_admin_id' => $actor->id, 'action' => 'workspace_delegate.'.$operation, 'subject_type' => 'user', 'subject_id' => $member->id, 'occurred_at' => now()])->save();

            return ['saved' => true, 'credentials' => $secret ? ['mobile' => $member->mobile, 'username' => $member->username, 'password' => $secret, 'login_url' => '/'.$tenant->slug.'/login'] : null];
        });
    }
}
