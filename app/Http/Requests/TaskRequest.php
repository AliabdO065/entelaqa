<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\OptionalEnglish;
use App\Policies\AcademicPolicy;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class TaskRequest extends FormRequest
{
    use OptionalEnglish;

    public function authorize(): bool
    {
        $task = $this->route('managedTask');
        if ($this->route('taskOperation') === 'progress') {
            return Gate::allows('progress', [$task, $this->route('taskAssignment')]);
        }

        return $task ? Gate::allows('manage', $task) : Gate::allows('manage', [AcademicPolicy::class, $this->route('adminTenant') ?? app(TenantContext::class)->get()]);
    }

    public function rules(): array
    {
        $rules = ['tenant_id' => ['prohibited'], 'role' => ['prohibited'], 'student_profile_id' => ['prohibited'], 'completed_at' => ['prohibited'], 'published_at' => ['prohibited']];

        return match ($this->route('taskOperation')) {
            'store', 'update' => [...$rules, 'title_ar' => ['required', 'string', 'max:160'], 'title_en' => ['nullable', 'string', 'max:160'],
                'description_ar' => ['required', 'string', 'max:5000'], 'description_en' => ['nullable', 'string', 'max:5000'],
                'instructions_ar' => ['nullable', 'string', 'max:5000'], 'instructions_en' => ['nullable', 'string', 'max:5000'],
                'priority' => ['required', 'in:low,normal,high'], 'due_at' => ['nullable', 'date', 'regex:/Z$/'], 'edit_revision' => ['nullable', 'integer', 'min:1'],
                'group_ids' => ['present', 'array', 'max:20'], 'group_ids.*' => ['integer', 'distinct'],
                'student_ids' => ['present', 'array', 'max:1000'], 'student_ids.*' => ['integer', 'distinct']],
            'progress' => [...$rules, 'status' => ['required', 'in:todo,in_progress,done'], 'expected_revision' => ['required', 'integer', 'min:1']],
            default => [...$rules, 'confirmed' => ['accepted']],
        };
    }

    public function messages(): array
    {
        $messages = [];
        foreach (['required', 'present', 'prohibited', 'string', 'max', 'min', 'integer', 'distinct', 'array', 'in', 'date', 'regex', 'accepted'] as $rule) {
            $messages['*.'.$rule] = __('tasks.'.($rule === 'required' ? 'required' : 'invalid'));
        }

        return $messages;
    }
}
