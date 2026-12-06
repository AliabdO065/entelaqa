<?php

namespace Database\Factories;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

class TenantFactory extends Factory
{
    protected $model = Tenant::class;

    public function definition(): array
    {
        return [
            'slug' => 'sample-'.fake()->unique()->numerify('##########'),
            'name_ar' => 'مساحة تعليمية تجريبية',
            'name_en' => 'Fictional Learning Studio',
            'timezone' => 'Africa/Cairo',
            'default_locale' => 'ar',
            'status' => 'active',
        ];
    }
}
