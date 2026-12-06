<?php

namespace Database\Factories;

use App\Models\Group;
use App\Models\Task;
use App\Models\TaskGroup;
use App\Models\Tenant;

class TaskGroupFactory extends TenantOwnedFactory
{
    protected $model = TaskGroup::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'task_id' => fn (array $a) => Task::factory()->forTenant($a['tenant_id'])->create()->id,
            'group_id' => fn (array $a) => Group::factory()->forTenant($a['tenant_id'])->create()->id,
        ];
    }
}
