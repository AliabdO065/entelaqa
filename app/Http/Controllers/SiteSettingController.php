<?php

namespace App\Http\Controllers;

use App\Http\Requests\SiteSettingRequest;
use App\Models\PlatformActivityLog;
use App\Models\SiteSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class SiteSettingController
{
    public function edit()
    {
        Gate::authorize('update', SiteSetting::class);
        $site = SiteSetting::findOrFail(1);

        return Inertia::render('SiteSettings', ['settings' => [...$site->only(['name_ar', 'name_en', 'subtitle_ar', 'subtitle_en', 'bio_ar', 'bio_en', 'public_contact_phone', 'public_contact_email', 'public_address_ar', 'public_address_en', 'subjects', 'brand_color', 'default_appearance', 'revision']),
            'photo_url' => $site->photo_path ? '/assets/platform/photo?v='.$site->revision : null], 'management' => ['admin' => true, 'base' => '/admin', 'name' => ['ar' => 'إدارة المنصة', 'en' => 'Platform administration']]]);
    }

    public function update(SiteSettingRequest $r)
    {
        $new = null;
        $old = null;
        try {
            DB::transaction(function () use ($r, &$new, &$old): void {
                $site = SiteSetting::whereKey(1)->lockForUpdate()->firstOrFail();
                Gate::forUser($r->user()->fresh())->authorize('update', SiteSetting::class);
                abort_if($site->revision !== (int) $r->validated('revision'), 409, __('inquiries.conflict'));
                $site->fill($r->safe()->except(['photo', 'remove_photo', 'revision']));
                $old = $site->photo_path;
                if ($r->file('photo')) {
                    $new = $r->file('photo')->store('platform-marketing', 'local');
                    if (! $new) {
                        throw new \RuntimeException('Photo storage failed.');
                    } $site->photo_path = $new;
                } elseif ($r->boolean('remove_photo')) {
                    $site->photo_path = null;
                }
                $site->revision++;
                $site->save();
                (new PlatformActivityLog)->forceFill(['actor_admin_id' => $r->user()->id, 'action' => 'site_settings.updated', 'subject_type' => 'site_settings', 'subject_id' => 1, 'occurred_at' => now()])->save();
            });
        } catch (\Throwable $e) {
            if ($new) {
                Storage::disk('local')->delete($new);
            } throw $e;
        }
        if ($old && ($new || $r->boolean('remove_photo'))) {
            Storage::disk('local')->delete($old);
        }

        return response()->json(['saved' => true])->header('Cache-Control', 'private, no-store');
    }

    public function photo(Request $r)
    {
        $path = SiteSetting::findOrFail(1)->photo_path;
        abort_unless($path && str_starts_with($path, 'platform-marketing/') && ! str_contains($path, '..') && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'public, max-age=0, must-revalidate']);
    }
}
