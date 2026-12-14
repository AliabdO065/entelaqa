<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\OptionalEnglish;
use App\Models\PlatformAdmin;
use App\Policies\AcademicPolicy;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class AssessmentRequest extends FormRequest
{
    use OptionalEnglish;

    public function authorize(): bool
    {
        $exam = $this->route('assessment');
        $op = $this->route('examOperation');
        if (in_array($op, ['start', 'save', 'submit'], true)) {
            return ! ($this->user() instanceof PlatformAdmin) && $this->user()->role->value === 'student'
                && Gate::allows('view', $exam) && (! $this->route('examAttempt') || Gate::allows('attempt', [$exam, $this->route('examAttempt')]));
        }

        return $exam ? Gate::allows('manage', $exam) : Gate::allows('manage', [AcademicPolicy::class, $this->route('adminTenant') ?? app(TenantContext::class)->get()]);
    }

    public function rules(): array
    {
        $base = ['tenant_id' => ['prohibited'], 'role' => ['prohibited'], 'student_profile_id' => ['prohibited'], 'awarded_mark' => ['prohibited'], 'published_at' => ['prohibited']];
        $score = ['required', 'regex:/\A(?:0|[1-9]\d{0,5})(?:\.\d{1,2})?\z/'];

        return match ($this->route('examOperation')) {
            'store', 'update' => [...$base,
                'title_ar' => ['required', 'string', 'max:160'], 'title_en' => ['nullable', 'string', 'max:160'],
                'instructions_ar' => ['nullable', 'string', 'max:10000'], 'instructions_en' => ['nullable', 'string', 'max:10000'],
                'mode' => ['required', 'in:online,manual'], 'group_id' => ['required', 'integer'],
                'maximum_mark' => $score, 'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:300'],
                'allowed_attempts' => ['required', 'integer', 'min:1', 'max:10'],
                'opens_at' => ['nullable', 'date', 'regex:/Z$/'], 'closes_at' => ['nullable', 'date', 'after:opens_at', 'regex:/Z$/'],
                'edit_revision' => ['nullable', 'integer', 'min:1'],
                'group_ids' => ['present', 'array', 'max:20'], 'group_ids.*' => ['integer', 'distinct'],
                'student_ids' => ['present', 'array', 'max:1000'], 'student_ids.*' => ['integer', 'distinct'],
                'questions' => ['present', 'array', 'max:100'], 'questions.*.type' => ['required', 'in:mcq,true_false,short_answer'],
                'questions.*.prompt_ar' => ['required', 'string', 'max:5000'], 'questions.*.prompt_en' => ['nullable', 'string', 'max:5000'],
                'questions.*.maximum_mark' => $score, 'questions.*.options' => ['present', 'array', 'max:6'],
                'questions.*.options.*.label_ar' => ['required', 'string', 'max:1000'], 'questions.*.options.*.label_en' => ['nullable', 'string', 'max:1000'],
                'questions.*.options.*.is_correct' => ['required', 'boolean']],
            'save', 'submit' => [...$base, 'expected_revision' => ['required', 'integer', 'min:0'],
                'answers' => ['present', 'array', 'max:100'], 'answers.*.question_id' => ['required', 'integer', 'distinct'],
                'answers.*.question_option_id' => ['nullable', 'integer'], 'answers.*.answer_text' => ['nullable', 'string', 'max:10000'],
                'confirmed' => $this->route('examOperation') === 'submit' ? ['accepted'] : ['nullable']],
            'grade' => [...$base, 'expected_revision' => ['required', 'integer', 'min:0'], 'confirmed' => ['accepted'],
                'grades' => ['required', 'array', 'max:100'], 'grades.*.question_id' => ['required', 'integer', 'distinct'],
                'grades.*.mark' => $score, 'grades.*.feedback' => ['nullable', 'string', 'max:2000']],
            'manual' => [...$base, 'student_id' => ['required', 'integer'], 'mark' => $score, 'feedback' => ['nullable', 'string', 'max:2000'],
                'expected_revision' => ['required', 'integer', 'min:1'], 'confirmed' => ['accepted']],
            default => [...$base, 'confirmed' => ['accepted']],
        };
    }

    public function messages(): array
    {
        return ['*' => __('assessments.invalid'), '*.required' => __('assessments.invalid'), '*.regex' => __('assessments.invalid'), '*.accepted' => __('attendance.confirmed')];
    }
}
