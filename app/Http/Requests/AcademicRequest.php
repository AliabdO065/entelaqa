<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\OptionalEnglish;
use App\Models\Tenant;
use App\Policies\AcademicPolicy;
use App\Rules\MeetingUrl;
use App\Support\AcademicStructure;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AcademicRequest extends FormRequest
{
    use OptionalEnglish;

    public function tenant(): Tenant
    {
        return $this->route('adminTenant') ?? app(TenantContext::class)->get();
    }

    public function authorize(): bool
    {
        return Gate::allows('manage', [AcademicPolicy::class, $this->tenant()]);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('student_ids'))) {
            $this->merge(['student_ids' => json_decode($this->input('student_ids'), true)]);
        }
    }

    public function rules(): array
    {
        $operation = $this->route('academicOperation');
        $rules = ['tenant_id' => ['prohibited'], 'role' => ['prohibited'], 'teacher_role' => ['prohibited'], 'auth_version' => ['prohibited'], 'deleted_at' => ['prohibited']];
        if (in_array($operation, ['archive', 'restore', 'delete'], true)) {
            return [...$rules, 'confirmed' => ['accepted']];
        }
        if ($operation === 'enrollments') {
            return [...$rules, 'action' => ['required', 'in:enroll,remove'], 'student_ids' => ['required', 'array', 'min:1', 'max:100'],
                'student_ids.*' => ['required', 'integer', 'distinct', Rule::exists('student_profiles', 'id')->where('tenant_id', $this->tenant()->id)->whereNull('deleted_at')]];
        }
        if ($operation === 'generate') {
            return [...$rules, 'from' => ['required', 'date_format:Y-m-d'], 'until' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'], 'confirmed' => ['accepted']];
        }
        if ($operation === 'structure') {
            $names = fn (string $layer) => ["layers.$layer.one.ar" => ['nullable', 'string', 'max:40'], "layers.$layer.one.en" => ['nullable', 'string', 'max:40'], "layers.$layer.many.ar" => ['nullable', 'string', 'max:40'], "layers.$layer.many.en" => ['nullable', 'string', 'max:40'], "layers.$layer.on" => ['sometimes', 'boolean']];

            return [...$rules, 'preset' => ['required', Rule::in(array_keys(AcademicStructure::PRESETS))], 'layers' => ['sometimes', 'array:'.implode(',', AcademicStructure::LAYERS)],
                ...array_merge(...array_map($names, AcademicStructure::LAYERS))];
        }
        if ($operation === 'private') {
            return [...$rules, 'student_profile_id' => ['required', 'integer']];
        }
        if ($operation === 'timezone') {
            return [...$rules, 'timezone' => ['required', 'string', 'max:64', 'timezone:all']];
        }
        $kind = $this->route('definitionType');
        $names = ['name_ar' => ['required', 'string', 'max:120'], 'name_en' => ['nullable', 'string', 'max:120']];
        if ($kind) {
            $rules = [...$rules, ...$names];
            if (in_array($kind, ['school_years', 'terms'], true)) {
                $rules = [...$rules, 'starts_on' => ['required', 'date_format:Y-m-d'], 'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on']];
                if ($kind === 'terms') {
                    $rules['school_year_id'] = $this->reference('school_years');
                }
            } else {
                $rules = [...$rules, 'code' => ['required', 'string', 'max:32', 'regex:/\A[a-zA-Z0-9_-]+\z/'], 'position' => ['sometimes', 'integer', 'between:0,65535']];
            }

            return $rules;
        }
        if ($operation === 'schedule') {
            return [...$rules, 'weekday' => ['required', 'integer', 'between:1,7'], 'local_start' => ['required', 'date_format:H:i'], 'local_end' => ['required', 'date_format:H:i', 'after:local_start'],
                'effective_from' => ['required', 'date_format:Y-m-d'], 'effective_until' => ['required', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
                'topic_ar' => ['required', 'string', 'max:255'], 'topic_en' => ['nullable', 'string', 'max:255'], 'location' => ['nullable', 'string', 'max:255'], 'meeting_url' => ['required', 'string', 'max:2048', new MeetingUrl]];
        }
        if ($operation === 'session') {
            return [...$rules, 'group_id' => $this->reference('groups'), 'title_ar' => ['required', 'string', 'max:255'], 'title_en' => ['nullable', 'string', 'max:255'],
                'date' => ['required', 'date_format:Y-m-d'], 'local_start' => ['required', 'date_format:H:i'], 'local_end' => ['required', 'date_format:H:i', 'after:local_start'],
                'meeting_url' => ['required_if:status,scheduled', 'nullable', 'string', 'max:2048', new MeetingUrl], 'status' => ['required', 'in:scheduled,completed,cancelled'], 'location' => ['nullable', 'string', 'max:255'], 'cancel_reason' => ['required_if:status,cancelled', 'nullable', 'string', 'max:1000']];
        }

        // Layers the workspace switched off are not asked for; ManageAcademics fills them.
        $layer = fn (string $table) => AcademicStructure::enabled($this->tenant(), $table) ? $this->reference($table, $table !== 'terms') : ['prohibited'];

        return [...$rules, ...$names, 'school_year_id' => $layer('school_years'), 'term_id' => $layer('terms'),
            'grade_level_id' => $layer('grade_levels'), 'subject_id' => $layer('subjects'),
            'teacher_id' => ['required', 'integer', Rule::exists('users', 'id')->where('tenant_id', $this->tenant()->id)->whereIn('role', ['owner', 'instructor'])->where(fn ($q) => $q->where(fn ($active) => $active->where('status', 'active')->whereNull('deleted_at'))->orWhere('id', $this->route('academicGroup')?->teacher_id ?? 0))],
            'capacity' => ['nullable', 'integer', 'between:1,1000'], 'location' => ['nullable', 'string', 'max:255'],
            'description_ar' => ['nullable', 'string', 'max:2000'], 'description_en' => ['nullable', 'string', 'max:2000']];
    }

    private function reference(string $table, bool $required = true): array
    {
        return [$required ? 'required' : 'nullable', 'integer', Rule::exists($table, 'id')->where('tenant_id', $this->tenant()->id)->whereNull('deleted_at')];
    }

    public function messages(): array
    {
        return ['*.required' => __('academic.required'), '*.required_if' => __('academic.required'), '*.accepted' => __('academic.required'),
            '*.exists' => __('academic.invalid'), '*.in' => __('academic.invalid'), '*.integer' => __('academic.invalid'), '*.between' => __('academic.invalid'),
            '*.date_format' => __('academic.invalid'), '*.after' => __('academic.invalid'), '*.after_or_equal' => __('academic.invalid'),
            '*.prohibited' => __('academic.invalid'), '*.string' => __('academic.invalid'), '*.max' => __('academic.invalid'), '*.regex' => __('academic.invalid'),
            '*.array' => __('academic.invalid'), '*.distinct' => __('academic.invalid'), '*.timezone' => __('academic.invalid'), '*.boolean' => __('academic.invalid')];
    }
}
