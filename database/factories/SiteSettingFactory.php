<?php

namespace Database\Factories;

use App\Models\SiteSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

class SiteSettingFactory extends Factory
{
    protected $model = SiteSetting::class;

    public function definition(): array
    {
        return ['id' => 1, 'name_ar' => 'منصة تجريبية', 'name_en' => 'Fictional Platform', 'subtitle_ar' => 'تعليم تجريبي', 'subtitle_en' => 'Fictional learning', 'bio_ar' => 'وصف تجريبي.', 'bio_en' => 'Fictional description.', 'brand_color' => 'indigo', 'default_appearance' => 'light'];
    }
}
