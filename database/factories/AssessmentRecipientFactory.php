<?php

namespace Database\Factories;

use App\Models\Assessment;
use App\Models\AssessmentRecipient;
use App\Models\StudentProfile;
use App\Models\Tenant;

class AssessmentRecipientFactory extends TenantOwnedFactory
{
    protected $model = AssessmentRecipient::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'assessment_id' => fn (array $a) => Assessment::factory()->forTenant($a['tenant_id'])->create()->id,
            'student_profile_id' => fn (array $a) => StudentProfile::factory()->forTenant($a['tenant_id'])->create()->id,
            'assigned_at' => '2026-11-07 08:00:00',
        ];
    }
}
