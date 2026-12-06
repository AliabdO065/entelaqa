<?php

namespace Database\Factories;

use App\Models\Assessment;
use App\Models\Group;
use App\Models\Tenant;

class AssessmentFactory extends TenantOwnedFactory
{
    protected $model = Assessment::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'group_id' => fn (array $a) => Group::factory()->forTenant($a['tenant_id'])->create()->id,
            'title_ar' => 'Sample assessment',
            'title_en' => 'Sample Assessment',
            'instructions_ar' => 'Sample instructions',
            'instructions_en' => 'Sample instructions',
            'mode' => 'online',
            'status' => 'draft',
            'maximum_mark' => '20.00',
            'duration_minutes' => 30,
            'opens_at' => '2026-11-09 08:00:00',
            'closes_at' => '2026-11-09 16:00:00',
        ];
    }

    public function manual(): static
    {
        return $this->state(['mode' => 'manual', 'duration_minutes' => null, 'opens_at' => null, 'closes_at' => null, 'assessed_on' => '2026-11-07']);
    }

    public function published(): static
    {
        return $this->state(['status' => 'scheduled', 'published_at' => '2026-11-07 08:00:00']);
    }
}
