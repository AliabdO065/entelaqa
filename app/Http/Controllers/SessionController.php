<?php

namespace App\Http\Controllers;

use App\Actions\AuthenticateSession;
use App\Actions\ChangePassword;
use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\LoginRequest;
use App\Policies\AccountPolicy;
use App\Support\Identity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SessionController
{
    public function create(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        $base = Identity::base($request);
        if ($user && (Identity::guard($request) === 'admin' || '/'.$user->tenant->slug === $base)) {
            return redirect($user->must_change_password ? $base.'/change-password' : Identity::home($user));
        }

        return Inertia::render('PublicLogin', ['teacher' => Identity::branding($request), 'action' => $base.'/login',
            'switchLogoutUrl' => $user ? '/'.$user->tenant->slug.'/logout' : null]);
    }

    public function store(LoginRequest $request, AuthenticateSession $authenticate): RedirectResponse
    {
        $account = $authenticate->handle($request);

        return redirect($account->must_change_password ? Identity::base($request).'/change-password' : Identity::home($account));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Gate::authorize('changePassword', [AccountPolicy::class, $request->user()]);
        $guard = Identity::guard($request);
        Auth::guard($guard)->logout();
        $request->session()->forget(['identity.'.$guard, 'url.intended']);
        // Preserve the independent guard while destroying the old session ID and CSRF token.
        $request->session()->migrate(true);
        $request->session()->regenerateToken();
        Inertia::clearHistory();

        return redirect(Identity::base($request).'/login');
    }

    public function edit(Request $request): Response
    {
        Gate::authorize('changePassword', [AccountPolicy::class, $request->user()]);

        return Inertia::render('ChangePassword', ['teacher' => Identity::branding($request),
            'action' => Identity::base($request).'/change-password', 'logoutUrl' => Identity::base($request).'/logout']);
    }

    public function update(ChangePasswordRequest $request, ChangePassword $change): RedirectResponse
    {
        $change->handle($request);

        return redirect(Identity::home($request->user()->fresh()));
    }
}
