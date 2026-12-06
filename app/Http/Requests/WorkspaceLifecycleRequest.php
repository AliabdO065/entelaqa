<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class WorkspaceLifecycleRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($operation = $this->route('operation')) {
            $this->merge(['action' => $operation]);
        }
    }

    public function authorize(): bool
    {
        return Gate::allows('lifecycle', $this->route('adminTenant'));
    }

    public function rules(): array
    {
        return ['action' => ['required', 'in:suspend,reactivate,archive,restore'], 'tenant_id' => ['prohibited'], 'role' => ['prohibited']];
    }

    public function messages(): array
    {
        return ['action.required' => __('workspace.required'), 'action.in' => __('workspace.invalid'), '*.prohibited' => __('workspace.prohibited')];
    }
}
