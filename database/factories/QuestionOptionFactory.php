<?php

namespace Database\Factories;

use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Tenant;

class QuestionOptionFactory extends TenantOwnedFactory
{
    protected $model = QuestionOption::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'question_id' => fn (array $a) => Question::factory()->forTenant($a['tenant_id'])->create()->id,
            'question_type' => fn (array $a) => Question::findOrFail($a['question_id'])->type->value,
            'position' => 1,
            'label_ar' => 'Sample option',
            'label_en' => 'Sample option',
            'is_correct' => false,
        ];
    }
}
