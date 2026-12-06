<?php

namespace Database\Factories;

use App\Models\StudentProfile;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\Tenant;

class TaskAssignmentFactory extends TenantOwnedFactory
{
    protected $model = TaskAssignment::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'task_id' => fn (array $a) => Task::factory()->forTenant($a['tenant_id'])->create()->id,
            'student_profile_id' => fn (array $a) => StudentProfile::factory()->forTenant($a['tenant_id'])->create()->id,
            'assigned_at' => '2026-11-07 08:00:00',
        ];
    }
}
