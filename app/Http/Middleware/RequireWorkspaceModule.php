<?php

namespace App\Http\Middleware;

use App\Models\PlatformAdmin;
use App\Support\TenantContext;
use App\Support\WorkspaceModules;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Hides a module's screens from a workspace that was not granted it. Platform administrators keep access. */
class RequireWorkspaceModule
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        if (! $request->user() instanceof PlatformAdmin) {
            abort_unless(WorkspaceModules::allows(app(TenantContext::class)->get(), $module), 404);
        }

        return $next($request);
    }
}
