<?php

namespace App\Support;

use App\Models\Tenant;
use Illuminate\Http\Request;

final class FinanceContext
{
    public static function tenant(Request $request): ?Tenant
    {
        return $request->routeIs('admin.*') ? $request->route('adminTenant') : app(TenantContext::class)->get();
    }

    public static function base(Request $request): string
    {
        $tenant = self::tenant($request);

        return $request->routeIs('admin.*') ? ($tenant ? '/admin/tenants/'.$tenant->id : '/admin') : '/'.$tenant->slug;
    }
}
