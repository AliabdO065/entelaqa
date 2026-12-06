<?php

namespace Database\Factories;

use App\Models\ClassSession;
use App\Models\Group;
use App\Models\Tenant;

class ClassSessionFactory extends TenantOwnedFactory
{
    protected $model = ClassSession::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'group_id' => fn (array $a) => Group::factory()->forTenant($a['tenant_id'])->create()->id,
            'teacher_id' => fn (array $a) => Group::findOrFail($a['group_id'])->teacher_id,
            'timezone' => fn (array $a) => Tenant::findOrFail($a['tenant_id'])->timezone,
            'title_ar' => 'Sample lesson',
            'title_en' => 'Sample Lesson',
            'starts_at' => '2026-11-07 14:00:00',
            'ends_at' => '2026-11-07 15:30:00',
            'status' => 'scheduled',
            'location' => 'Sample Room 01',
        ];
    }
}
