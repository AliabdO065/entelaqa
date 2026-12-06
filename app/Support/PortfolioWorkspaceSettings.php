<?php

namespace App\Support;

use App\Models\Tenant;

final class PortfolioWorkspaceSettings
{
    public const FIELDS = ['public_contact_phone', 'public_contact_email', 'public_address_ar', 'public_address_en', 'experience_ar', 'experience_en', 'specializations', 'public_grade_levels', 'brand_color', 'default_appearance'];

    public static function fingerprint(Tenant $tenant): string
    {
        return hash_hmac('sha256', json_encode($tenant->only([...self::FIELDS, 'name_ar', 'name_en', 'headline_ar', 'headline_en', 'bio_ar', 'bio_en', 'introduction_ar', 'introduction_en', 'published_at']), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), config('app.key'));
    }

    public static function data(Tenant $tenant): array
    {
        $data = $tenant->only(self::FIELDS);
        foreach (self::FIELDS as $field) {
            $data[$field] ??= in_array($field, ['specializations', 'public_grade_levels'], true) ? [] : '';
        }

        return [...$data, 'public_enabled' => (bool) $tenant->published_at, 'expected_fingerprint' => self::fingerprint($tenant)];
    }
}
