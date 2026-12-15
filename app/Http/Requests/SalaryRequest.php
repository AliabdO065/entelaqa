<?php

namespace App\Http\Requests;

use App\Policies\SalaryPolicy;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SalaryRequest extends FormRequest
{
    public function tenant()
    {
        return $this->route('adminTenant') ?? app(TenantContext::class)->get();
    }

    public function authorize(): bool
    {
        return Gate::allows('manage', [SalaryPolicy::class, $this->tenant()]);
    }

    public function rules(): array
    {
        $common = ['teacher_id' => ['required', 'integer'], 'tenant_id' => ['prohibited'], 'role' => ['prohibited'], 'amount' => ['prohibited'], 'finance_entry_id' => ['prohibited']];

        return $this->route('salaryOperation') === 'plan' ? [...$common, 'month' => ['required', 'date_format:Y-m'], 'basis' => ['required', 'in:monthly,session,percentage'], 'rate' => ['required', 'regex:/\A\d{1,8}(?:\.\d{1,2})?\z/', 'numeric', 'min:0', 'max:'.($this->input('basis') === 'percentage' ? '100' : '99999999.99')], 'expected_revision' => ['required', 'integer', 'min:0']] : [...$common, 'month' => ['required', 'date_format:Y-m'], 'quote' => ['required', 'string', 'size:64'], 'request_key' => ['required', 'uuid'], 'confirmed' => ['accepted']];
    }

    public function messages(): array
    {
        return ['*.required' => __('academic.required'), '*.prohibited' => __('academic.invalid'), '*.regex' => __('academic.invalid'), '*.max' => __('academic.invalid'), '*.min' => __('academic.invalid')];
    }
}
