<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;

/** Numeric per-action limits must not share buckets across unrelated routes or identity guards. */
class ScopedThrottleRequests extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $guard = $request->routeIs('admin.*') ? 'admin' : 'web';
        $actor = Auth::guard($guard)->user();
        $target = $request->route('adminTenant');
        $tenant = $target instanceof Tenant ? $target->id : (is_numeric($target) ? (int) $target : $actor?->tenant_id);

        return hash('sha256', implode('|', [$guard, $actor?->id ?? 'guest', $tenant ?? 'platform', $request->route()?->uri() ?? '', $actor ? '' : $request->ip()]));
    }
}
