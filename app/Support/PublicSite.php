<?php

namespace App\Support;

use App\Models\SiteSetting;
use Illuminate\Support\Str;

class PublicSite
{
    public function data(): array
    {
        $s = SiteSetting::findOrFail(1);

        return ['baseUrl' => rtrim(config('app.url'), '/'), 'name' => ['ar' => $s->name_ar, 'en' => $s->name_en], 'subtitle' => ['ar' => $s->subtitle_ar, 'en' => $s->subtitle_en],
            'bio' => ['ar' => $s->bio_ar, 'en' => $s->bio_en], 'contactPhone' => $s->public_contact_phone, 'contactEmail' => $s->public_contact_email,
            'address' => ['ar' => $s->public_address_ar ?? '', 'en' => $s->public_address_en ?? ''], 'subjects' => $s->subjects ?? [],
            'photoUrl' => $s->photo_path ? '/assets/platform/photo?v='.$s->revision : null, 'brandColor' => $s->brand_color, 'defaultAppearance' => $s->default_appearance];
    }

    public function seo(array $content, string $path): void
    {
        $locale = app()->getLocale();
        $title = ($content['displayName'] ?? $content['name'])[$locale];
        $copy = ($content['introduction'] ?? $content['bio'])[$locale] ?? '';
        $copy = $copy ?: (($content['biography'] ?? [])[$locale] ?? $title);
        request()->attributes->set('publicSeo', ['title' => $title, 'description' => Str::limit(strip_tags($copy), 160),
            'canonical' => rtrim(config('app.url'), '/').$path, 'image' => isset($content['avatarUrl']) ? $content['avatarUrl'] : ($content['photoUrl'] ?? null)]);
        request()->attributes->set('publicAppearance', $content['defaultAppearance'] ?? 'light');
    }
}
