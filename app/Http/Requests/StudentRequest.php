<?php

namespace App\Http\Requests;

use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Support\AccountUsername;
use App\Support\PhoneNumber;
use App\Support\ReservedSlugs;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StudentRequest extends FormRequest
{
    public function tenant(): Tenant
    {
        return $this->route('adminTenant') ?? app(TenantContext::class)->get();
    }

    public function authorize(): bool
    {
        return Gate::allows('create', [StudentProfile::class, $this->tenant()]);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('username'))) {
            $this->merge(['username' => AccountUsername::normalize($this->input('username'))]);
        }
        foreach (['mobile', 'guardian_mobile'] as $key) {
            if ($this->filled($key)) {
                $this->merge([$key => PhoneNumber::normalize($this->input($key)) ?? 'invalid']);
            }
        }
        if (is_string($this->input('group_ids'))) {
            $this->merge(['group_ids' => json_decode($this->input('group_ids'), true)]);
        }
    }

    public static function fields(Tenant $tenant, ?StudentProfile $student = null): array
    {
        return ['name_ar' => ['required', 'string', 'max:120'], 'name_en' => ['nullable', 'string', 'max:120'],
            'username' => ['nullable', 'string', 'max:32', 'regex:'.AccountUsername::PATTERN, Rule::unique('users', 'username')->where('tenant_id', $tenant->id)->ignore($student?->user_id)],
            'mobile' => ['required', 'regex:/^\+[1-9][0-9]{7,14}$/', Rule::unique('users', 'mobile')->where('tenant_id', $tenant->id)->ignore($student?->user_id)],
            'slug' => ['nullable', 'string', 'max:64', function ($attribute, $value, $fail) {
                if (! ReservedSlugs::valid($value)) {
                    $fail(__('workspace.slug'));
                }
            }, Rule::unique('student_slugs', 'slug')->where('tenant_id', $tenant->id)->ignore($student?->slugs()->where('slug', $student->slug)->value('id'))],
            'status' => ['sometimes', 'in:active,suspended'],
            'grade_level_id' => ['nullable', 'integer', Rule::exists('grade_levels', 'id')->where('tenant_id', $tenant->id)->whereNull('deleted_at')],
            'group_ids' => ['sometimes', 'array', 'max:20'], 'group_ids.*' => ['integer', 'distinct', Rule::exists('groups', 'id')->where('tenant_id', $tenant->id)->where('status', 'active')->whereNull('deleted_at')],
            'guardian_name' => ['nullable', 'string', 'max:120'], 'guardian_mobile' => ['nullable', 'regex:/^\+[1-9][0-9]{7,14}$/'],
            'biography' => ['nullable', 'string', 'max:2000'], 'teacher_notes' => ['nullable', 'string', 'max:3000'],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=1600,max_height=1600'], 'remove_photo' => ['sometimes', 'boolean'],
            'tenant_id' => ['prohibited'], 'role' => ['prohibited'], 'password' => ['prohibited'], 'user_id' => ['prohibited'], 'auth_version' => ['prohibited'], 'photo_path' => ['prohibited'], 'must_change_password' => ['prohibited'], 'deleted_at' => ['prohibited']];
    }

    public function rules(): array
    {
        return self::fields($this->tenant(), $this->route('managedStudent'));
    }

    public function messages(): array
    {
        return ['*.required' => __('workspace.required'), '*.prohibited' => __('workspace.prohibited'), '*.max' => __('workspace.limit'),
            '*.exists' => __('student.invalid_target'), '*.regex' => __('identity.phone'), '*.in' => __('workspace.status'),
            'mobile.unique' => __('workspace.duplicate_phone'), 'slug.unique' => __('workspace.duplicate_slug'), 'photo.*' => __('workspace.avatar'),
            'username.unique' => __('identity.username_taken'), 'username.regex' => __('identity.username'),
            '*.integer' => __('workspace.invalid'), '*.array' => __('workspace.invalid'), '*.string' => __('workspace.invalid'),
            '*.distinct' => __('student.duplicate'), '*.boolean' => __('workspace.invalid'), '*.accepted' => __('workspace.required'),
            '*.required_if' => __('workspace.required'), '*.present_if' => __('workspace.required')];
    }
}
