<?php

namespace App\Http\Requests;

use App\Models\StudentProfile;
use App\Rules\PasswordBytes;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StudentOperationRequest extends StudentRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        foreach (['ids'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => json_decode($this->input($key), true)]);
            }
        }
    }

    public function authorize(): bool
    {
        return Gate::allows('create', [StudentProfile::class, $this->tenant()]);
    }

    public function rules(): array
    {
        $rules = ['action' => ['required', 'in:archive,restore,groups,reset,delete'],
            'confirmed' => ['accepted'], 'current_password' => ['required_if:action,reset', 'nullable', 'string', 'max:128', new PasswordBytes],
            'group_ids' => ['present_if:action,groups', 'array', 'max:20'],
            'group_ids.*' => ['integer', 'distinct', Rule::exists('groups', 'id')->where('tenant_id', $this->tenant()->id)->where('status', 'active')->whereNull('deleted_at')],
            'tenant_id' => ['prohibited'], 'role' => ['prohibited'], 'password' => ['prohibited']];
        if (! $this->route('managedStudent')) {
            $rules['ids'] = ['required', 'array', 'min:1', 'max:100'];
            $rules['ids.*'] = ['required', 'integer', 'distinct', Rule::exists('student_profiles', 'id')->where('tenant_id', $this->tenant()->id)];
        }

        return $rules;
    }
}
