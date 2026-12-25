<?php

namespace App\Actions;

use App\Enums\AccountRole;
use App\Enums\AccountStatus;
use App\Models\ActivityLog;
use App\Models\PlatformAdmin;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\TeamPolicy;
use App\Support\AccountPasswords;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ManageTeam
{
    public function run(User|PlatformAdmin $operator, Tenant $tenant, string $operation, array $data, ?int $memberId = null): array
    {
        return DB::transaction(function () use ($operator, $tenant, $operation, $data, $memberId): array {
            $tenant = Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $actor = $operator instanceof PlatformAdmin ? PlatformAdmin::whereKey($operator->id)->lockForUpdate()->first() : $operator->fresh();
            abort_unless($actor && $actor->auth_version === $operator->auth_version, 403);
            Gate::forUser($actor)->authorize('manage', [TeamPolicy::class, $tenant]);
            if ($operation === 'settings') {
                abort_unless($actor instanceof PlatformAdmin, 403);
                $tenant->team_enabled = (bool) $data['enabled'];
                $tenant->save();
                User::withTrashed()->forTenant($tenant)->where('role', 'instructor')->increment('auth_version');
                $this->audit($actor, $tenant, 'team.settings', $tenant->id);

                return ['saved' => true];
            }
            abort_unless($tenant->team_enabled, 403);
            if ($operation === 'assign') {
                $teacher = User::forTenant($tenant)->whereKey($data['teacher_id'])->whereIn('role', ['owner', 'instructor'])->where('status', 'active')->firstOrFail();
                $rows = StudentProfile::forTenant($tenant)->whereKey(array_column($data['students'], 'id'))->orderBy('id')->lockForUpdate()->get();
                abort_unless($rows->count() === count($data['students']), 404);
                $expected = collect($data['students'])->keyBy('id');
                foreach ($rows as $student) {
                    abort_unless((int) $student->assigned_teacher_user_id === (int) $expected[$student->id]['expected_teacher_id'], 409, __('team.conflict'));
                    if ($student->assigned_teacher_user_id === $teacher->id) {
                        continue;
                    }
                    // Close memberships/withdraw future rosters, retaining every historical row.
                    app(ManageEnrollments::class)->replace($student, []);
                    $student->forceFill(['assigned_teacher_user_id' => $teacher->id, 'assigned_teacher_user_role' => $teacher->role->value])->save();
                    $this->audit($actor, $tenant, 'team.student_assigned', $student->id);
                }

                return ['saved' => true];
            }
            $member = $memberId ? User::withTrashed()->forTenant($tenant)->where('role', 'instructor')->whereKey($memberId)->lockForUpdate()->firstOrFail() : null;
            if ($member) {
                abort_unless($member->auth_version === (int) $data['expected_version'], 409, __('team.conflict'));
            }
            $secret = null;
            if (in_array($operation, ['store', 'update'], true)) {
                abort_if($member?->trashed(), 404);
                if (! $member) {
                    $secret = AccountPasswords::generate();
                    $member = (new User)->forceFill(['tenant_id' => $tenant->id, 'role' => AccountRole::Instructor, 'password' => $secret, 'status' => AccountStatus::Active, 'must_change_password' => true]);
                }
                $member->forceFill(['name_ar' => $data['name_ar'], 'name_en' => ($data['name_en'] ?? null) ?: $data['name_ar'], 'mobile' => $data['mobile'] ?? null, 'username' => $data['username']]);
            } elseif ($operation === 'reset') {
                abort_if($member->trashed(), 404);
                if (! Hash::check($data['current_password'], $actor->password)) {
                    throw ValidationException::withMessages(['current_password' => __('identity.current_password')]);
                }
                $secret = AccountPasswords::generate();
                $member->forceFill(['password' => $secret, 'must_change_password' => true, 'password_changed_at' => now()]);
            } elseif (in_array($operation, ['suspend', 'reactivate', 'archive', 'restore'], true)) {
                if ($operation === 'restore') {
                    abort_unless($member->trashed(), 409);
                    $member->restore();
                } else {
                    abort_if($member->trashed(), 404);
                }
                $member->status = match ($operation) {
                    'suspend' => AccountStatus::Suspended,'archive' => AccountStatus::Archived,default => AccountStatus::Active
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
            $this->audit($actor, $tenant, 'team.'.$operation, $member->id);

            return ['saved' => true, 'credentials' => $secret ? [['name' => $member->name_ar, 'mobile' => $member->mobile, 'username' => $member->username, 'password' => $secret, 'login_url' => '/'.$tenant->slug.'/login']] : []];
        });
    }

    private function audit(User|PlatformAdmin $actor, Tenant $tenant, string $action, int $id): void
    {
        (new ActivityLog)->forceFill(['tenant_id' => $tenant->id, $actor instanceof PlatformAdmin ? 'actor_admin_id' : 'actor_user_id' => $actor->id, 'action' => $action, 'subject_type' => str_contains($action, 'student') ? 'student_profile' : 'team', 'subject_id' => $id, 'occurred_at' => now()])->save();
    }
}
