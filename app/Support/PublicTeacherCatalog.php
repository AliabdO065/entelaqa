<?php

namespace App\Support;

use App\Models\TenantSlug;

class PublicTeacherCatalog
{
    public function reserved(string $slug): bool
    {
        return TenantSlug::where('slug', $slug)->exists();
    }

    public function teacher(string $slug): ?array
    {
        $tenant = app(WorkspaceSlugs::class)->resolve($slug);
        if (! $tenant || $tenant->status->value !== 'active' || ! $tenant->published_at || $tenant->published_at->isFuture()) {
            return null;
        }
        $pair = fn (string $key): array => ['ar' => $tenant->{$key.'_ar'} ?? '', 'en' => $tenant->{$key.'_en'} ?? ''];
        request()->attributes->set('publicTenant', $tenant);

        return ['slug' => $tenant->slug, 'isTemplate' => false, 'displayName' => $pair('name'),
            'headline' => $tenant->headline_ar && $tenant->headline_en ? $pair('headline') : $pair('name'),
            'introduction' => $pair('introduction'), 'biography' => $pair('bio'),
            'experience' => $tenant->experience_ar && $tenant->experience_en ? $pair('experience') : null,
            'subjects' => $tenant->specializations ?? [], 'levels' => $tenant->public_grade_levels ?? [], 'courses' => [],
            'avatarUrl' => $tenant->avatar_path ? '/assets/teachers/'.$tenant->slug.'/avatar' : null,
            'contactPhone' => $tenant->public_contact_phone, 'contactEmail' => $tenant->public_contact_email,
            'address' => ['ar' => $tenant->public_address_ar ?? '', 'en' => $tenant->public_address_en ?? ''], 'brandColor' => $tenant->brand_color, 'defaultAppearance' => $tenant->default_appearance];
    }
}
