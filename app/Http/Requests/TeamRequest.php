<?php

namespace App\Http\Requests;

use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Policies\TeamPolicy;
use App\Rules\PasswordBytes;
use App\Support\AccountUsername;
use App\Support\PhoneNumber;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class TeamRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->route('teamOperation') === 'settings' && ! $this->user() instanceof PlatformAdmin) {
            return false;
        }

        return Gate::allows('manage', [TeamPolicy::class, $this->tenant()]);
    }

    public function tenant(): Tenant
    {
        return $this->route('adminTenant') ?? app(TenantContext::class)->get();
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
        $base = ['tenant_id' => ['prohibited'], 'role' => ['prohibited'], 'password' => ['prohibited'], 'confirmed' => ['required', 'accepted']];
        $op = $this->route('teamOperation');
        if ($op === 'settings') {
            return [...$base, 'enabled' => ['required', 'boolean']];
        }
        if ($op === 'assign') {
            return [...$base, 'teacher_id' => ['required', 'integer'], 'students' => ['required', 'array', 'min:1', 'max:100'], 'students.*' => ['required', 'array:id,expected_teacher_id'], 'students.*.id' => ['required', 'integer', 'distinct'], 'students.*.expected_teacher_id' => ['nullable', 'integer']];
        }
        if (in_array($op, ['suspend', 'reactivate', 'archive', 'restore', 'reset'], true)) {
            return [...$base, 'expected_version' => ['required', 'integer', 'min:1'], 'current_password' => [$op === 'reset' ? 'required' : 'nullable', 'string', 'max:128', new PasswordBytes]];
        }
        $tenant = $this->tenant();
        $id = $this->route('teamMember');

        return [...$base, 'name_ar' => ['required', 'string', 'max:120'], 'name_en' => ['nullable', 'string', 'max:120'],
            'mobile' => ['nullable', 'string', 'regex:/\A\+[1-9][0-9]{7,14}\z/', Rule::unique('users', 'mobile')->where('tenant_id', $tenant->id)->ignore($id)],
            'username' => ['required', 'string', 'max:32', 'regex:'.AccountUsername::PATTERN, Rule::unique('users', 'username')->where('tenant_id', $tenant->id)->ignore($id)],
            'expected_version' => [$id ? 'required' : 'nullable', 'integer', 'min:1']];
    }

    public function messages(): array
    {
        return ['*.required' => __('team.required'), '*.accepted' => __('team.confirm'), '*.unique' => __('team.duplicate'), '*.regex' => __('team.invalid'), '*.prohibited' => __('team.invalid'), '*.integer' => __('team.invalid'), '*.max' => __('team.invalid'), '*.array' => __('team.invalid'), '*.distinct' => __('team.invalid'), '*.boolean' => __('team.invalid')];
    }
}
