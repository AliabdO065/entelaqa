<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\OptionalEnglish;
use App\Models\Tenant;
use App\Support\AccountUsername;
use App\Support\PhoneNumber;
use App\Support\ReservedSlugs;
use App\Support\StudyTools;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class WorkspaceRequest extends FormRequest
{
    use OptionalEnglish;

    public function authorize(): bool
    {
        $tenant = $this->route('adminTenant');
        if ($this->routeIs('admin.*')) {
            return $tenant ? Gate::allows('update', $tenant) : Gate::allows('create', Tenant::class);
        }

        return Gate::allows('update', app(TenantContext::class)->get());
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('username'))) {
            $this->merge(['username' => AccountUsername::normalize($this->input('username'))]);
        }
        foreach (['specializations', 'public_grade_levels', 'study_tools'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => json_decode($this->input($key), true)]);
            }
        }
        foreach (['mobile', 'public_contact_phone'] as $key) {
            if ($this->filled($key)) {
                $this->merge([$key => PhoneNumber::normalize($this->input($key)) ?? 'invalid']);
            }
        }
    }

    public function rules(): array
    {
        $admin = $this->routeIs('admin.*');
        $tenant = $this->route('adminTenant');
        $rules = ['name_ar' => ['required', 'string', 'max:120'], 'name_en' => ['nullable', 'string', 'max:120'],
            'published' => ['required', 'boolean'], 'public_contact_phone' => ['nullable', 'regex:/^\+[1-9][0-9]{7,14}$/'],
            'avatar' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=1600,max_height=1600'],
            'remove_avatar' => ['sometimes', 'boolean'],
            'public_contact_email' => ['nullable', 'email', 'max:254'], 'public_address_ar' => ['nullable', 'string', 'max:255'], 'public_address_en' => ['nullable', 'string', 'max:255'],
            'brand_color' => ['sometimes', 'in:indigo,emerald'], 'default_appearance' => ['sometimes', 'in:light,dark'],
            'specializations' => ['present', 'array', 'max:20'], 'public_grade_levels' => ['present', 'array', 'max:20'],
            'tenant_id' => ['prohibited'], 'role' => ['prohibited'], 'password' => ['prohibited'], 'auth_version' => ['prohibited'],
            'team_enabled' => ['prohibited'], 'community_enabled' => ['prohibited'], 'study_tools' => ['prohibited'], 'avatar_path' => ['prohibited'], 'deleted_at' => ['prohibited'], 'user_id' => ['prohibited']];
        foreach (['bio', 'headline', 'introduction', 'experience'] as $field) {
            foreach (['ar', 'en'] as $language) {
                $rules[$field.'_'.$language] = ['nullable', 'string', 'max:'.($field === 'headline' ? 200 : 3000)];
            }
        }
        foreach (['specializations', 'public_grade_levels'] as $field) {
            $rules[$field.'.*'] = ['array:ar,en'];
            $rules[$field.'.*.ar'] = ['required', 'string', 'max:120'];
            $rules[$field.'.*.en'] = ['nullable', 'string', 'max:120'];
        }
        foreach (['owner_name_ar', 'owner_name_en', 'mobile', 'username', 'email', 'slug', 'status', 'owner_status'] as $field) {
            $rules[$field] = ['prohibited'];
        }
        if ($admin) {
            $rules['team_enabled'] = ['sometimes', 'boolean'];
            $rules['community_enabled'] = ['sometimes', 'boolean'];
            $rules['study_tools'] = ['sometimes', 'nullable', 'array', 'max:'.count(StudyTools::TOOLS)];
            $rules['study_tools.*'] = ['string', 'distinct', Rule::in(StudyTools::TOOLS)];
            $rules['username'] = ['nullable', 'string', 'max:32', 'regex:'.AccountUsername::PATTERN];
            if ($tenant) {
                $rules['username'][] = Rule::unique('users', 'username')->where('tenant_id', $tenant->id)->ignore($tenant->owner?->id);
            }
            $rules['owner_name_ar'] = ['required', 'string', 'max:120'];
            $rules['owner_name_en'] = ['nullable', 'string', 'max:120'];
            $rules['mobile'] = ['nullable', 'regex:/^\+[1-9][0-9]{7,14}$/'];
            if ($tenant) {
                $rules['mobile'][] = Rule::unique('users', 'mobile')->where('tenant_id', $tenant->id)->ignore($tenant->owner?->id);
            }
            $rules['email'] = ['nullable', 'email', 'max:254'];
            $rules['status'] = ['required', Rule::in(['active', 'suspended'])];
            $rules['owner_status'] = ['required', Rule::in(['active', 'suspended'])];
            $unique = Rule::unique('tenant_slugs', 'slug');
            if ($tenant) {
                $unique->ignore($tenant->slugs()->where('slug', $tenant->slug)->value('id'));
            }
            $rules['slug'] = ['bail', 'required', 'string', 'min:3', 'max:64', function ($attribute, $value, $fail) {
                if (! ReservedSlugs::valid($value)) {
                    $fail(__('workspace.slug'));
                }
            }, $unique, Rule::unique('tenants', 'slug')->ignore($tenant?->id)];
        }

        return $rules;
    }

    public function messages(): array
    {
        return ['*.required' => __('workspace.required'), '*.prohibited' => __('workspace.prohibited'),
            '*.max' => __('workspace.limit'), 'slug.unique' => __('workspace.duplicate_slug'),
            'mobile.regex' => __('identity.phone'), 'email.email' => __('workspace.email'),
            'mobile.unique' => __('workspace.duplicate_phone'), 'public_contact_email.email' => __('inquiries.email'),
            'username.unique' => __('identity.username_taken'), 'username.regex' => __('identity.username'),
            'avatar.*' => __('workspace.avatar'), 'public_contact_phone.regex' => __('identity.phone'),
            '*.in' => __('workspace.status'), '*.boolean' => __('workspace.invalid'), '*.array' => __('workspace.invalid')];
    }
}
