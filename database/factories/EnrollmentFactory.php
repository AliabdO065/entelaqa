<?php

namespace Database\Factories;

use App\Models\Enrollment;
use App\Models\Group;
use App\Models\StudentProfile;
use App\Models\Tenant;

class EnrollmentFactory extends TenantOwnedFactory
{
    protected $model = Enrollment::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'group_id' => fn (array $a) => Group::factory()->forTenant($a['tenant_id'])->create()->id,
            'student_profile_id' => fn (array $a) => StudentProfile::factory()->forTenant($a['tenant_id'])->create()->id,
            'joined_at' => '2026-09-01 08:00:00',
        ];
    }
}
