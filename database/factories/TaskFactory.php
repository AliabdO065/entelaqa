<?php

namespace Database\Factories;

use App\Models\Task;
use App\Models\Tenant;

class TaskFactory extends TenantOwnedFactory
{
    protected $model = Task::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'title_ar' => 'Sample homework',
            'title_en' => 'Sample Homework',
            'instructions_ar' => 'Sample text instructions',
            'instructions_en' => 'Sample text instructions',
            'due_at' => '2026-11-10 18:00:00',
            'status' => 'draft',
        ];
    }
}
