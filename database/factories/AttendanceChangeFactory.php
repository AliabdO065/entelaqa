<?php

namespace Database\Factories;

use App\Models\AttendanceChange;
use App\Models\AttendanceRecord;
use App\Models\Tenant;

class AttendanceChangeFactory extends TenantOwnedFactory
{
    protected $model = AttendanceChange::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'attendance_record_id' => fn (array $a) => AttendanceRecord::factory()->forTenant($a['tenant_id'])->create()->id,
            'revision' => 1, 'kind' => 'recorded', 'status' => fn (array $a) => AttendanceRecord::findOrFail($a['attendance_record_id'])->status->value,
            'source' => 'manual', 'actor_user_id' => fn (array $a) => AttendanceRecord::findOrFail($a['attendance_record_id'])->marked_by_user_id,
            'actor_admin_id' => fn (array $a) => AttendanceRecord::findOrFail($a['attendance_record_id'])->marked_by_admin_id, 'occurred_at' => now()];
    }
}
