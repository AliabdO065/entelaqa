<?php

namespace App\Http\Middleware;

use App\Enums\AccountRole;
use App\Enums\AccountStatus;
use App\Support\Identity;
use App\Support\ReservedSlugs;
use App\Support\TenantContext;
use App\Support\WorkspaceSlugs;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class IdentitySession
{
    public function handle(Request $request, Closure $next, string $area, string $access = 'protected'): Response
    {
        $guardName = $area === 'admin' ? 'admin' : 'web';
        Auth::shouldUse($guardName);
        if ($area !== 'admin') {
            $slug = $request->route('teacherSlug');
            abort_unless(is_string($slug) && ReservedSlugs::valid($slug), 404);
            $tenant = app(WorkspaceSlugs::class)->resolve($slug);
            abort_unless($tenant && $tenant->status === AccountStatus::Active, 404);
            abort_if($tenant->slug !== $slug && ! ($request->isMethod('GET') || $request->isMethod('HEAD')), 404);
            app(TenantContext::class)->set($tenant);
        }
        $guard = Auth::guard($guardName);
        $user = $guard->user();
        if ($user) {
            $current = $user->fresh();
            if ($current) {
                $guard->setUser($current);
                $user = $current;
            } else {
                $guard->logout();
                $request->session()->forget('identity.'.$guardName);
                $request->session()->migrate(true);
                $request->session()->regenerateToken();
                $user = null;
            }
        }
        if ($user && ($user->status !== AccountStatus::Active || $user->trashed()
            || $request->session()->get('identity.'.$guardName.'.version') !== $user->auth_version
            || ($guardName === 'web' && $user->role === AccountRole::Instructor && ! $user->tenant?->team_enabled)
            || ($guardName === 'web' && ($user->tenant?->status !== AccountStatus::Active || $user->tenant->trashed())))) {
            $guard->logout();
            $request->session()->forget('identity.'.$guardName);
            $request->session()->migrate(true);
            $request->session()->regenerateToken();
            $user = null;
        }
        if ($access === 'guest') {
            if ($area !== 'admin' && ($redirect = app(WorkspaceSlugs::class)->redirect($request, $tenant, $slug))) {
                return $redirect;
            }

            return $next($request);
        }
        if (! $user) {
            return redirect(Identity::base($request).'/login');
        }
        abort_if($guardName === 'web' && $user->tenant_id !== app(TenantContext::class)->get()->id, 404);
        if ($guardName === 'web' && $user->role === AccountRole::Instructor) {
            $section = $request->segment(2);
            abort_unless(in_array($section, ['login', 'admin', 'dashboard', 'students', 'groups', 'sessions', 'academics', 'exams', 'grades', 'tasks', 'attendance', 'qr', 'resources', 'change-password', 'logout'], true)
                || $request->routeIs('tenant.payroll.*') || $request->route('studentSlug') !== null, 403);
            abort_if($section === 'academics' && ! $request->isMethodSafe(), 403);
        }
        if ($area !== 'admin' && ($redirect = app(WorkspaceSlugs::class)->redirect($request, $tenant, $slug))) {
            return $redirect;
        }
        if ($guardName === 'web' && $request->segment(2) === 'community') {
            abort_unless(app(TenantContext::class)->get()->community_enabled, 403);
        }
        if ($user->must_change_password && ! $request->routeIs('*.password.*', '*.logout')) {
            return redirect(Identity::base($request).'/change-password');
        }

        return $next($request);
    }
}
