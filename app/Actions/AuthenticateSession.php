<?php

namespace App\Actions;

use App\Enums\AccountRole;
use App\Enums\AccountStatus;
use App\Http\Requests\LoginRequest;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Support\Identity;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AuthenticateSession
{
    public function handle(LoginRequest $request): User|PlatformAdmin
    {
        $guardName = Identity::guard($request);
        $tenant = $guardName === 'web' ? app(TenantContext::class)->get() : null;
        $field = $request->credentialField();
        $existing = Auth::guard($guardName)->user();
        if ($existing) {
            throw ValidationException::withMessages([$field => __('identity.logout_first')]);
        }
        $query = $tenant ? User::forTenant($tenant) : PlatformAdmin::query();
        $key = '';
        $account = DB::transaction(function () use ($query, $request, $field, $guardName, $tenant, &$key): User|PlatformAdmin {
            $account = $query->where($field, $request->validated($field))->lockForUpdate()->first();
            // Both login methods share the same account bucket; aliases cannot reset its limit.
            $identity = $account ? 'account:'.$account->id : $field.':'.$request->validated($field);
            $key = 'login:'.hash('sha256', $guardName.':'.($tenant?->id ?? 'platform').':'.$identity.':'.$request->ip());
            if (RateLimiter::tooManyAttempts($key, 5)) {
                throw ValidationException::withMessages([$field => __('identity.throttled', ['seconds' => RateLimiter::availableIn($key)])])->status(429);
            }
            // The dummy hash avoids the fast nonexistent-account path. It authenticates nobody.
            $validPassword = Hash::check($request->validated('password'), $account?->password ?? '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
            if (! $validPassword || ! $account || $account->status !== AccountStatus::Active
                || ($account instanceof User && $account->role === AccountRole::Instructor && ! $tenant->team_enabled)
                || ($account instanceof User && $account->role === AccountRole::Student && ! $account->studentProfile()->exists())) {
                RateLimiter::hit($key, 60);
                throw ValidationException::withMessages([$field => __('identity.failed')]);
            }
            if (Hash::needsRehash($account->password)) {
                $account->forceFill(['password' => $request->validated('password')])->save();
            }
            $account->forceFill(['last_login_at' => now()])->save();

            return $account;
        });
        Auth::guard($guardName)->login($account, false);
        $request->session()->regenerate(true);
        $request->session()->put('identity.'.$guardName.'.version', $account->auth_version);
        $request->session()->forget('url.intended');
        RateLimiter::clear($key);
        Inertia::clearHistory();

        return $account;
    }
}
