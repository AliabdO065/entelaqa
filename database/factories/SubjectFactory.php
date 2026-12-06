<?php

namespace Database\Factories;

use App\Models\Subject;
use App\Models\Tenant;

class SubjectFactory extends TenantOwnedFactory
{
    protected $model = Subject::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'name_ar' => 'Sample subject',
            'name_en' => 'Sample Subject',
            'code' => 'sub-'.fake()->unique()->numerify('########'),
            'position' => 1,
        ];
    }
}
