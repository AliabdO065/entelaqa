<?php

namespace App\Http\Requests;

use App\Policies\FinancePolicy;
use App\Support\FinanceContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class FinanceRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('amount'))) {
            $this->merge(['amount' => strtr(trim($this->input('amount')), array_combine(preg_split('//u', '٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹٫', -1, PREG_SPLIT_NO_EMPTY), str_split('01234567890123456789.')))]);
        }
    }

    public function authorize(): bool
    {
        return Gate::allows('manage', [FinancePolicy::class, FinanceContext::tenant($this)]);
    }

    public function rules(): array
    {
        $base = ['tenant_id' => ['prohibited'], 'role' => ['prohibited'], 'created_by_user_id' => ['prohibited'], 'created_by_admin_id' => ['prohibited']];
        $money = ['required', 'regex:/\A\d{1,8}(?:\.\d{1,2})?\z/', 'gt:0'];
        $today = now(FinanceContext::tenant($this)?->timezone ?? 'Africa/Cairo')->toDateString();

        return [...$base, ...match ($this->route('financeOperation')) {
            'plan' => ['expected_plans' => ['required', 'array', 'max:200'], 'expected_plans.*' => ['nullable', 'integer', 'min:1'], 'student_ids' => ['required', 'array', 'min:1', 'max:200'], 'student_ids.*' => ['required', 'integer', 'distinct'], 'kind' => ['required', 'in:monthly,session,course'], 'amount' => $money, 'starts_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today, 'after_or_equal:'.now()->subMonths(24)->toDateString()], 'label' => ['nullable', 'string', 'max:120'], 'confirmed' => ['accepted'], 'request_key' => ['required', 'uuid']],
            'receipt' => ['student_id' => [FinanceContext::tenant($this) ? 'required' : 'prohibited', 'integer'], 'amount' => $money, 'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today], 'description' => ['nullable', 'string', 'max:240'], 'request_key' => ['required', 'uuid']],
            'expense' => ['amount' => $money, 'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today], 'category' => ['required', 'in:rent,transport,materials,salaries,hosting,marketing,utilities,other'], 'description' => ['required', 'string', 'max:240'], 'request_key' => ['required', 'uuid']],
            'void' => ['confirmed' => ['accepted'], 'reason' => ['required', 'string', 'min:3', 'max:240']],
            'stop' => ['expected_plan_id' => ['required', 'integer', 'min:1'], 'student_id' => ['required', 'integer'], 'confirmed' => ['accepted'], 'reason' => ['required', 'string', 'min:3', 'max:240']],
            'adjust' => ['amount' => ['required', 'regex:/\A\d{1,8}(?:\.\d{1,2})?\z/', 'gte:0'], 'reason' => ['required', 'string', 'min:3', 'max:240'], 'expected_revision' => ['required', 'integer', 'min:1'], 'confirmed' => ['accepted']],
            'sync' => ['after' => ['nullable', 'integer', 'min:0']],
            default => [],
        }];
    }

    public function messages(): array
    {
        $messages = [];
        foreach (['required', 'prohibited', 'integer', 'distinct', 'in', 'regex', 'gt', 'gte', 'date_format', 'before_or_equal', 'after_or_equal', 'accepted', 'string', 'min', 'max', 'array', 'uuid'] as $rule) {
            $messages['*.'.$rule] = __('finance.invalid');
        }

        return $messages;
    }
}
