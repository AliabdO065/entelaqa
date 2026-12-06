<?php

namespace Database\Factories;

use App\Models\TaskAssignment;
use App\Models\TaskSubmission;
use App\Models\Tenant;

class TaskSubmissionFactory extends TenantOwnedFactory
{
    protected $model = TaskSubmission::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'task_assignment_id' => fn (array $a) => TaskAssignment::factory()->forTenant($a['tenant_id'])->create()->id,
            'status' => 'draft',
            'body' => null,
            'revision' => 1,
        ];
    }
}
