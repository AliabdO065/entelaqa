<?php

namespace App\Http\Requests;

use App\Policies\AccountPolicy;
use App\Rules\PasswordBytes;
use App\Support\AccountPasswords;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::forUser($this->user())->allows('changePassword', [AccountPolicy::class, $this->user()]);
    }

    public function rules(): array
    {
        return ['current_password' => ['required', 'string', 'max:128', new PasswordBytes],
            'password' => ['required', 'string', 'max:128', new PasswordBytes, 'confirmed', 'different:current_password', AccountPasswords::rule()],
            'role' => ['prohibited'], 'tenant_id' => ['prohibited'], 'user_id' => ['prohibited'],
            'mobile' => ['prohibited'], 'status' => ['prohibited'], 'auth_version' => ['prohibited'],
            'username' => ['prohibited'],
            'must_change_password' => ['prohibited']];
    }

    public function messages(): array
    {
        return ['*.required' => __('identity.password_required'), '*.prohibited' => __('identity.prohibited'),
            'password.*' => __('identity.password_rules')];
    }
}
