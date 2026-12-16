<?php

namespace App\Support;

use App\Models\Portfolio;
use App\Models\Tenant;

final class WorkspaceBrand
{
    public function data(Tenant $tenant): array
    {
        $name = ['ar' => $tenant->name_ar, 'en' => $tenant->name_en];
        $brand = ['name' => $name, 'label' => '', 'imageUrl' => null, 'href' => '/'.$tenant->slug];
        $owner = $tenant->owner;
        if (! $owner || $owner->status->value !== 'active') {
            return $brand;
        }
        // Public branding only: intentionally independent of an assistant's educational roster.
        $portfolio = Portfolio::withoutGlobalScope('instructor')->where('tenant_id', $tenant->id)->where('user_id', $owner->id)->where('published', true)->first();
        if ($portfolio && app(PublicPortfolio::class)->resolve($portfolio->handle)) {
            $brand['href'] = '/'.$portfolio->handle;
            $brand['label'] = $portfolio->brand_label ?? '';
            $brand['imageUrl'] = $portfolio->image_path && $portfolio->brand_mode !== 'text' ? '/p/'.$portfolio->handle.'/image?v='.$portfolio->revision : null;
        }
        if (! $brand['imageUrl'] && (! $portfolio || $portfolio->brand_mode !== 'text') && $tenant->published_at && $tenant->published_at->isPast() && $tenant->avatar_path) {
            $brand['imageUrl'] = '/assets/teachers/'.$tenant->slug.'/avatar';
        }

        return $brand;
    }
}
