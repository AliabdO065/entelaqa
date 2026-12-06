<?php

namespace Database\Factories;

use App\Models\AssessmentAttempt;
use App\Models\AssessmentRecipient;
use App\Models\Tenant;

class AssessmentAttemptFactory extends TenantOwnedFactory
{
    protected $model = AssessmentAttempt::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'assessment_id' => fn (array $a) => AssessmentRecipient::factory()->forTenant($a['tenant_id'])->create()->assessment_id,
            'student_profile_id' => fn (array $a) => AssessmentRecipient::forTenant($a['tenant_id'])->where('assessment_id', $a['assessment_id'])->firstOrFail()->student_profile_id,
            'status' => 'in_progress',
            'started_at' => '2026-11-09 10:00:00',
            'deadline_at' => '2026-11-09 10:30:00',
        ];
    }
}
