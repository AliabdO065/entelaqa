<?php

namespace Database\Factories;

use App\Models\SchoolYear;
use App\Models\Tenant;
use App\Models\Term;

class TermFactory extends TenantOwnedFactory
{
    protected $model = Term::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'school_year_id' => fn (array $a) => (SchoolYear::forTenant($a['tenant_id'])->first() ?? SchoolYear::factory()->forTenant($a['tenant_id'])->create())->id,
            'name_ar' => 'Sample term',
            'name_en' => 'Sample Term',
            'starts_on' => '2026-09-01',
            'ends_on' => '2027-01-31',
        ];
    }
}
