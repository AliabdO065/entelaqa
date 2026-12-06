<?php

namespace Database\Factories;

use App\Models\AttendanceRecord;
use App\Models\SessionRosterEntry;
use App\Models\Tenant;
use App\Models\User;

class AttendanceRecordFactory extends TenantOwnedFactory
{
    protected $model = AttendanceRecord::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'class_session_id' => fn (array $a) => SessionRosterEntry::factory()->forTenant($a['tenant_id'])->create()->class_session_id,
            'student_profile_id' => fn (array $a) => SessionRosterEntry::forTenant($a['tenant_id'])->where('class_session_id', $a['class_session_id'])->firstOrFail()->student_profile_id,
            'status' => 'present',
            'source' => 'manual',
            'marked_at' => '2026-11-07 14:05:00',
            'marked_by_user_id' => fn (array $a) => (User::forTenant($a['tenant_id'])->where('role', 'owner')->first() ?? User::factory()->forTenant($a['tenant_id'])->owner()->create())->id,
        ];
    }
}
