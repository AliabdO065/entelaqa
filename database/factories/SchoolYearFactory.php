<?php

namespace Database\Factories;

use App\Models\SchoolYear;
use App\Models\Tenant;

class SchoolYearFactory extends TenantOwnedFactory
{
    protected $model = SchoolYear::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'name_ar' => 'Sample school year',
            'name_en' => 'Sample School Year',
            'starts_on' => '2026-09-01',
            'ends_on' => '2027-08-31',
        ];
    }
}
