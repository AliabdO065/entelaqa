<?php

namespace Database\Factories;

use App\Models\Assessment;
use App\Models\Question;
use App\Models\Tenant;

class QuestionFactory extends TenantOwnedFactory
{
    protected $model = Question::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'assessment_id' => fn (array $a) => Assessment::factory()->forTenant($a['tenant_id'])->create()->id,
            'type' => 'mcq',
            'position' => 1,
            'prompt_ar' => 'Sample question?',
            'prompt_en' => 'Sample question?',
            'maximum_mark' => '5.00',
        ];
    }

    public function trueFalse(): static
    {
        return $this->state(['type' => 'true_false']);
    }

    public function shortAnswer(): static
    {
        return $this->state(['type' => 'short_answer']);
    }
}
