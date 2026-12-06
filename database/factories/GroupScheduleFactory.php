<?php

namespace Database\Factories;

use App\Models\Group;
use App\Models\GroupSchedule;
use App\Models\Tenant;

class GroupScheduleFactory extends TenantOwnedFactory
{
    protected $model = GroupSchedule::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'group_id' => fn (array $a) => Group::factory()->forTenant($a['tenant_id'])->create()->id,
            'weekday' => 1, 'local_start' => '16:00', 'local_end' => '17:00',
            'effective_from' => fn (array $a) => Group::findOrFail($a['group_id'])->schoolYear->starts_on->format('Y-m-d'),
            'effective_until' => fn (array $a) => Group::findOrFail($a['group_id'])->schoolYear->ends_on->format('Y-m-d'),
            'timezone' => 'Africa/Cairo', 'topic_ar' => 'حصة تجريبية', 'topic_en' => 'Fictional lesson'];
    }
}
