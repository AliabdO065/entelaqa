<?php

namespace App\Http\Requests;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

class InquiryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['mobile' => PhoneNumber::normalize($this->input('mobile')) ?? 'invalid']);
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'min:2', 'max:120'], 'mobile' => ['required', 'regex:/\A\+[1-9][0-9]{7,14}\z/'],
            'email' => ['nullable', 'email', 'max:254'], 'type' => ['required', 'in:student,teacher,parent,other'], 'message' => ['required', 'string', 'min:10', 'max:2000'],
            'website' => ['nullable', 'string', 'max:200'], 'form_token' => ['required', 'string', 'max:2048'], 'tenant_id' => ['prohibited'], 'status' => ['prohibited'], 'private_notes' => ['prohibited'], 'role' => ['prohibited']];
    }

    public function messages(): array
    {
        $result = [];
        foreach (['required', 'regex', 'max', 'min', 'in', 'string', 'prohibited'] as $rule) {
            $result['*.'.$rule] = __('inquiries.'.($rule === 'required' ? 'required' : 'invalid'));
        }

        return [...$result, 'mobile.regex' => __('inquiries.phone'), 'email.email' => __('inquiries.email')];
    }
}
