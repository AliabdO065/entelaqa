<?php

namespace Database\Factories;

use App\Models\GradeLevel;
use App\Models\Tenant;

class GradeLevelFactory extends TenantOwnedFactory
{
    protected $model = GradeLevel::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'name_ar' => 'Sample grade',
            'name_en' => 'Sample Grade',
            'code' => 'grade-'.fake()->unique()->numerify('########'),
            'position' => 1,
        ];
    }
}
