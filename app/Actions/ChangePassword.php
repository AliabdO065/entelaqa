<?php

namespace App\Actions;

use App\Enums\AccountStatus;
use App\Http\Requests\ChangePasswordRequest;
use App\Models\ActivityLog;
use App\Models\PlatformActivityLog;
use App\Models\User;
use App\Support\Identity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ChangePassword
{
    public function handle(ChangePasswordRequest $request): void
    {
        $actor = $request->user();
        $version = DB::transaction(function () use ($actor, $request): int {
            $account = $actor->newQuery()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            if ($account->status !== AccountStatus::Active || ! Hash::check($request->validated('current_password'), $account->password) || $account->auth_version !== $actor->auth_version) {
                throw ValidationException::withMessages(['current_password' => __('identity.current_password')]);
            }
            $account->forceFill(['password' => $request->validated('password'), 'must_change_password' => false,
                'auth_version' => $account->auth_version + 1, 'password_changed_at' => now(), 'remember_token' => null])->save();
            $audit = ['action' => 'account.password_changed', 'subject_type' => $account instanceof User ? 'user' : 'platform_admin',
                'subject_id' => $account->id, 'occurred_at' => now()];
            if ($account instanceof User) {
                (new ActivityLog)->forceFill([...$audit, 'tenant_id' => $account->tenant_id, 'actor_user_id' => $account->id])->save();
            } else {
                PlatformActivityLog::create([...$audit, 'actor_admin_id' => $account->id]);
            }

            return $account->auth_version;
        });
        $request->session()->put('identity.'.Identity::guard($request).'.version', $version);
        $request->session()->regenerate(true);
        $request->session()->regenerateToken();
        Inertia::clearHistory();
    }
}
