<?php

namespace App\Http\Requests;

use App\Rules\PasswordBytes;
use App\Support\AccountUsername;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['login_method' => $this->input('login_method', 'mobile')]);
        if ($this->credentialField() === 'mobile') {
            $this->merge(['mobile' => PhoneNumber::normalize($this->input('mobile'))]);
        } elseif (is_string($this->input('username'))) {
            $this->merge(['username' => AccountUsername::normalize($this->input('username'))]);
        }
    }

    public function credentialField(): string
    {
        return $this->input('login_method') === 'username' && ! $this->routeIs('admin.*') ? 'username' : 'mobile';
    }

    public function rules(): array
    {
        $username = $this->credentialField() === 'username';

        return ['login_method' => ['required', $this->routeIs('admin.*') ? 'in:mobile' : 'in:mobile,username'],
            'mobile' => $username ? ['prohibited'] : ['required', 'string', 'max:16'],
            'username' => $username ? ['bail', 'required', 'string', 'max:32', 'regex:'.AccountUsername::PATTERN] : ['prohibited'],
            'password' => ['required', 'string', 'max:128', new PasswordBytes],
            'role' => ['prohibited'], 'tenant_id' => ['prohibited'], 'user_id' => ['prohibited'],
            'status' => ['prohibited'], 'must_change_password' => ['prohibited']];
    }

    public function messages(): array
    {
        return ['mobile.required' => __('identity.phone'), 'password.required' => __('identity.password_required'),
            'username.*' => __('identity.username'), 'login_method.*' => __('identity.login_method'),
            '*.prohibited' => __('identity.prohibited')];
    }
}
