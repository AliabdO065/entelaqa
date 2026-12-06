<?php

namespace Database\Factories;

use App\Models\AssessmentAttempt;
use App\Models\AttemptAnswer;
use App\Models\Question;
use App\Models\Tenant;

class AttemptAnswerFactory extends TenantOwnedFactory
{
    protected $model = AttemptAnswer::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'assessment_attempt_id' => fn (array $a) => AssessmentAttempt::factory()->forTenant($a['tenant_id'])->create()->id,
            'assessment_id' => fn (array $a) => AssessmentAttempt::findOrFail($a['assessment_attempt_id'])->assessment_id,
            'question_id' => fn (array $a) => Question::factory()->forTenant($a['tenant_id'])->create(['assessment_id' => $a['assessment_id']])->id,
            'question_type' => fn (array $a) => Question::findOrFail($a['question_id'])->type->value,
            'saved_at' => '2026-11-09 10:05:00',
            'revision' => 1,
        ];
    }
}
