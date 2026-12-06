<?php

namespace Database\Factories;

use App\Models\Assessment;
use App\Models\AssessmentGroup;
use App\Models\Tenant;

class AssessmentGroupFactory extends TenantOwnedFactory
{
    protected $model = AssessmentGroup::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'assessment_id' => fn (array $a) => Assessment::factory()->forTenant($a['tenant_id'])->create()->id,
            'group_id' => fn (array $a) => Assessment::findOrFail($a['assessment_id'])->group_id];
    }
}
