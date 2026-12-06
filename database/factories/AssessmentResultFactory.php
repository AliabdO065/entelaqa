<?php

namespace Database\Factories;

use App\Models\AssessmentAttempt;
use App\Models\AssessmentResult;
use App\Models\Tenant;

class AssessmentResultFactory extends TenantOwnedFactory
{
    protected $model = AssessmentResult::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'assessment_attempt_id' => fn (array $a) => AssessmentAttempt::factory()->forTenant($a['tenant_id'])->create()->id,
            'assessment_id' => fn (array $a) => AssessmentAttempt::findOrFail($a['assessment_attempt_id'])->assessment_id,
            'student_profile_id' => fn (array $a) => AssessmentAttempt::findOrFail($a['assessment_attempt_id'])->student_profile_id,
            'assessment_mode' => 'online',
            'mark' => '8.50',
            'graded_at' => '2026-11-09 10:30:00',
        ];
    }
}
