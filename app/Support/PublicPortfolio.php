<?php

namespace App\Support;

use App\Models\Portfolio;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

class PublicPortfolio
{
    public function resolve(string $handle): ?Portfolio
    {
        $reservation = DB::table('portfolio_handles')->where('handle', $handle)->first();
        if (! $reservation) {
            return null;
        }
        // Public presentation lookup retains its own publication/lifecycle allowlist gates.
        $row = Portfolio::withoutGlobalScope('instructor')->where('tenant_id', $reservation->tenant_id)->whereKey($reservation->portfolio_id)->where('published', true)->with('user')->first();
        if (! $row || ! $row->user || $row->user->status->value !== 'active') {
            return null;
        }
        $tenant = Tenant::find($row->tenant_id);
        if (! $tenant || $tenant->status->value !== 'active' || ! $tenant->published_at || $tenant->published_at->isFuture() || ! WorkspaceModules::allows($tenant, 'library')) {
            return null;
        }
        if ($row->user->role->value === 'student' && ! $row->user->studentProfile()->exists()) {
            return null;
        }

        return $row;
    }

    public function data(Portfolio $row): array
    {
        $tenant = Tenant::findOrFail($row->tenant_id);
        $team = $row->user->role->value === 'owner' ? collect($row->team ?? [])->map(fn ($member, $i) => ['name' => $member['name'], 'role' => $member['role'], 'imageUrl' => ! empty($member['image_path']) ? '/p/'.$row->handle.'/team/'.$i.'/image?v='.$row->revision : null])->values()->all() : [];

        return ['name' => ['ar' => $row->name_ar, 'en' => $row->name_en], 'headline' => ['ar' => $row->headline_ar, 'en' => $row->headline_en], 'bio' => ['ar' => $row->bio_ar, 'en' => $row->bio_en],
            'interests' => $row->interests ?? [], 'skills' => $row->skills, 'services' => $row->services, 'team' => $team, 'brandMode' => $row->brand_mode, 'brandLabel' => $row->brand_label ?? '',
            'imageUrl' => $row->brand_mode !== 'text' ? ($row->image_path ? '/p/'.$row->handle.'/image' : ($row->user->role->value === 'owner' && $tenant->avatar_path ? '/assets/teachers/'.$tenant->slug.'/avatar' : null)) : null, 'kind' => $row->user->role->value === 'owner' ? 'teacher' : 'student', 'path' => '/'.$row->handle, 'loginUrl' => '/'.$tenant->slug.'/login', 'accent' => $tenant->brand_color, 'defaultAppearance' => $tenant->default_appearance];
    }
}
