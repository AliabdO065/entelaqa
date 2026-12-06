<?php

namespace App\Support;

use App\Enums\AccountRole;
use App\Models\Tenant;
use App\Models\TenantSlug;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class WorkspaceSlugs
{
    public function resolve(string $slug): ?Tenant
    {
        if (! ReservedSlugs::valid($slug)) {
            return null;
        }

        // Routing metadata precedes actor/tenant resolution; it exposes no educational rows.
        $tenant = Tenant::where('slug', $slug)->first() ?? TenantSlug::withoutGlobalScope('instructor')->where('slug', $slug)->first()?->tenant;
        if ($tenant) {
            return $tenant;
        }
        $portfolio = app(PublicPortfolio::class)->resolve($slug);

        return $portfolio?->user->role === AccountRole::Owner
            ? Tenant::find($portfolio->tenant_id) : null;
    }

    public function redirect(Request $request, Tenant $tenant, string $slug): ?Response
    {
        if ($tenant->slug === $slug) {
            return null;
        }
        abort_unless($request->isMethod('GET') || $request->isMethod('HEAD'), 404);
        $tail = substr($request->getPathInfo(), strlen('/'.$slug));
        $public = $tail === '' || $tail === '/login';

        return redirect('/'.$tenant->slug.$tail, $public ? 301 : 302)
            ->header('Cache-Control', 'private, no-store');
    }
}
