<?php

namespace Database\Factories;

use App\Models\PlatformAdmin;
use Illuminate\Database\Eloquent\Factories\Factory;

class PlatformAdminFactory extends Factory
{
    protected $model = PlatformAdmin::class;

    public function definition(): array
    {
        return [
            'name_ar' => 'Sample administrator',
            'name_en' => 'Sample Administrator',
            'mobile' => '+999'.fake()->unique()->numerify('##########'),
            'password' => bin2hex(random_bytes(32)),
            'status' => 'active',
            'locale' => 'ar',
            'appearance' => 'light',
            'must_change_password' => true,
            'auth_version' => 1,
        ];
    }
}
