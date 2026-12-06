<?php

namespace Database\Factories;

use App\Models\TaskAssignment;
use App\Models\TaskAssignmentChange;
use App\Models\Tenant;

class TaskAssignmentChangeFactory extends TenantOwnedFactory
{
    protected $model = TaskAssignmentChange::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'task_assignment_id' => fn (array $a) => TaskAssignment::factory()->forTenant($a['tenant_id'])->create()->id,
            'actor_user_id' => fn (array $a) => TaskAssignment::findOrFail($a['task_assignment_id'])->studentProfile->user_id,
            'revision' => 2, 'previous_status' => 'todo', 'status' => 'in_progress', 'occurred_at' => now()];
    }
}
