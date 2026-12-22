<?php

namespace App\Http\Requests;

use App\Models\PlatformAdmin;
use App\Rules\PasswordBytes;
use App\Support\AccountUsername;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class WorkspaceDelegateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof PlatformAdmin && Gate::allows('update', $this->route('adminTenant'));
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('mobile')) {
            $this->merge(['mobile' => PhoneNumber::normalize($this->input('mobile')) ?? 'invalid']);
        }
        if ($this->filled('username')) {
            $this->merge(['username' => AccountUsername::normalize($this->input('username'))]);
        }
    }

    public function rules(): array
    {
        $operation = $this->route('delegateOperation', 'store');
        $base = ['confirmed' => ['required', 'accepted'], 'tenant_id' => ['prohibited'], 'role' => ['prohibited'], 'workspace_delegate' => ['prohibited'], 'user_id' => ['prohibited'], 'password' => ['prohibited']];
        if ($operation !== 'store') {
            $base['expected_version'] = ['required', 'integer', 'min:1'];
        }
        if ($operation === 'reset') {
            $base['current_password'] = ['required', 'string', 'max:128', new PasswordBytes];
        }
        if (! in_array($operation, ['store', 'update'], true)) {
            return $base;
        }
        $tenant = $this->route('adminTenant');
        $member = $this->route('delegateMember');

        return [...$base, 'name_ar' => ['required', 'string', 'max:120'], 'name_en' => ['nullable', 'string', 'max:120'],
            'mobile' => ['required', 'string', 'regex:/\A\+[1-9][0-9]{7,14}\z/', Rule::unique('users', 'mobile')->where('tenant_id', $tenant->id)->ignore($member)],
            'username' => ['required', 'string', 'max:32', 'regex:'.AccountUsername::PATTERN, Rule::unique('users', 'username')->where('tenant_id', $tenant->id)->ignore($member)]];
    }

    public function messages(): array
    {
        return ['*.required' => __('team.required'), '*.accepted' => __('team.confirm'), '*.unique' => __('team.duplicate'), '*.regex' => __('team.invalid'), '*.prohibited' => __('team.invalid')];
    }
}
