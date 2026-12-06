<?php

namespace Database\Factories;

use App\Models\ActivityLog;
use App\Models\Tenant;

class ActivityLogFactory extends TenantOwnedFactory
{
    protected $model = ActivityLog::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'action' => 'system.sample.created',
            'occurred_at' => '2026-11-07 08:00:00',
            'metadata' => ['sample' => true],
        ];
    }
}
