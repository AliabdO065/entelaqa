<?php

namespace Database\Factories;

use App\Models\ClassSession;
use App\Models\SessionRosterEntry;
use App\Models\StudentProfile;
use App\Models\Tenant;

class SessionRosterEntryFactory extends TenantOwnedFactory
{
    protected $model = SessionRosterEntry::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'class_session_id' => fn (array $a) => ClassSession::factory()->forTenant($a['tenant_id'])->create()->id,
            'student_profile_id' => fn (array $a) => StudentProfile::factory()->forTenant($a['tenant_id'])->create()->id,
        ];
    }
}
