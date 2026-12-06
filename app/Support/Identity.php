<?php

namespace App\Support;

use App\Enums\AccountRole;
use App\Models\PlatformAdmin;
use App\Models\User;
use Illuminate\Http\Request;

final class Identity
{
    public static function guard(Request $request): string
    {
        return $request->routeIs('admin.*') ? 'admin' : 'web';
    }

    public static function base(Request $request): string
    {
        return self::guard($request) === 'admin' ? '/admin' : '/'.app(TenantContext::class)->get()->slug;
    }

    public static function home(User|PlatformAdmin $user): string
    {
        if ($user instanceof PlatformAdmin) {
            return '/admin';
        }
        $base = '/'.$user->tenant->slug;
        if (in_array($user->role, [AccountRole::Owner, AccountRole::Instructor], true)) {
            return $base.'/dashboard';
        }
        $profile = $user->studentProfile;
        abort_unless($profile, 403);

        return $base.'/'.$profile->slug;
    }

    public static function branding(Request $request): array
    {
        if (self::guard($request) === 'admin') {
            return ['slug' => 'admin', 'displayName' => ['ar' => 'إدارة المنصة', 'en' => 'Platform administration'], 'hasPublicPage' => false];
        }
        $tenant = app(TenantContext::class)->get();

        return ['slug' => $tenant->slug, 'displayName' => ['ar' => $tenant->name_ar, 'en' => $tenant->name_en],
            'hasPublicPage' => (bool) ($tenant->published_at && $tenant->published_at->isPast())];
    }
}
