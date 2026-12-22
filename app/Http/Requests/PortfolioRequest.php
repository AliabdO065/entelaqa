<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\OptionalEnglish;
use App\Models\Portfolio;
use App\Support\PhoneNumber;
use App\Support\PortfolioWorkspaceSettings;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class PortfolioRequest extends FormRequest
{
    use OptionalEnglish;

    public function messages(): array
    {
        $messages = [];
        foreach (['required', 'required_with', 'present', 'prohibited', 'string', 'regex', 'min', 'max', 'size', 'email', 'in', 'array', 'boolean', 'integer', 'mimes', 'mimetypes', 'dimensions', 'file', 'uuid', 'distinct', 'extensions'] as $rule) {
            $messages['*.'.$rule] = __('portfolio.invalid');
        }

        return $messages;
    }

    protected function prepareForValidation(): void
    {
        foreach (['skills', 'services', 'team', 'workspace_settings', 'interests'] as $field) {
            if (is_string($this->input($field))) {
                $decoded = json_decode($this->input($field), true);
                if (is_array($decoded)) {
                    $this->merge([$field => $decoded]);
                }
            }
        }
        $workspace = $this->input('workspace_settings');
        if (is_array($workspace) && is_string($workspace['public_contact_phone'] ?? null) && trim($workspace['public_contact_phone']) !== '') {
            $workspace['public_contact_phone'] = PhoneNumber::normalize($workspace['public_contact_phone']) ?? 'invalid';
            $this->merge(['workspace_settings' => $workspace]);
        }
    }

    public function authorize(): bool
    {
        return Gate::allows('update', (new Portfolio)->forceFill(['tenant_id' => app(TenantContext::class)->get()->id, 'user_id' => $this->user()->portfolioUserId()]));
    }

    public function rules(): array
    {
        return ['tenant_id' => ['prohibited'], 'user_id' => ['prohibited'], 'role' => ['prohibited'], 'expected_revision' => ['required', 'integer', 'min:0'],
            'handle' => ['required', 'string', 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', 'min:3', 'max:40'],
            'name_ar' => ['required', 'string', $this->has('workspace_settings') ? 'max:120' : 'max:160'], 'name_en' => ['nullable', 'string', $this->has('workspace_settings') ? 'max:120' : 'max:160'],
            'headline_ar' => ['required', 'string', 'max:160'], 'headline_en' => ['nullable', 'string', 'max:160'],
            'bio_ar' => ['required', 'string', 'max:3000'], 'bio_en' => ['nullable', 'string', 'max:3000'],
            'skills' => ['present', 'array', 'max:12'], 'skills.*.ar' => ['required', 'string', 'max:80'], 'skills.*.en' => ['nullable', 'string', 'max:80'],
            'services' => ['present', 'array', 'max:6'], 'services.*.title.ar' => ['required', 'string', 'max:120'], 'services.*.title.en' => ['nullable', 'string', 'max:120'],
            'services.*.description.ar' => ['required', 'string', 'max:500'], 'services.*.description.en' => ['nullable', 'string', 'max:500'],
            'brand_mode' => ['required', 'in:photo,logo,text'], 'brand_label' => ['nullable', 'string', 'max:12'],
            'published' => ['required', 'boolean'], 'remove_image' => ['sometimes', 'boolean'],
            'interests' => ['sometimes', 'array', 'max:12'],
            'interests.*' => ['array:category,name'],
            'interests.*.category' => ['required', 'in:hobby,sport,game,talent'],
            'interests.*.name' => ['required', 'array:ar,en'],
            'interests.*.name.ar' => ['required', 'string', 'max:80'],
            'interests.*.name.en' => ['nullable', 'string', 'max:80'],
            'team' => ['sometimes', 'array', $this->user()->role->value === 'owner' ? 'max:8' : 'max:0'],
            'team.*' => ['array:id,name,role,remove_image'],
            'team.*.id' => ['required', 'uuid', 'distinct'], 'team.*.name' => ['required', 'string', 'max:120'], 'team.*.role' => ['required', 'string', 'max:160'],
            'team.*.remove_image' => ['sometimes', 'boolean'],
            'team_images' => [$this->user()->role->value === 'owner' ? 'sometimes' : 'prohibited', 'array', 'max:8'],
            'team_images.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:1024', 'dimensions:max_width=1600,max_height=1600'],
            ...$this->workspaceRules(),
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048', 'dimensions:max_width=1600,max_height=1600']];
    }

    private function workspaceRules(): array
    {
        $prefix = 'workspace_settings.';
        $rules = ['workspace_settings' => [$this->user()->role->value === 'owner' ? 'sometimes' : 'prohibited', 'array:'.implode(',', [...PortfolioWorkspaceSettings::FIELDS, 'public_enabled', 'expected_fingerprint'])],
            $prefix.'expected_fingerprint' => [$this->has('workspace_settings') ? 'required' : 'sometimes', 'string', 'size:64'], $prefix.'public_enabled' => [$this->has('workspace_settings') ? 'required' : 'sometimes', 'boolean'],
            $prefix.'public_contact_phone' => ['nullable', 'regex:/^\+[1-9][0-9]{7,14}$/'], $prefix.'public_contact_email' => ['nullable', 'email', 'max:254'],
            $prefix.'brand_color' => ['sometimes', 'in:indigo,emerald'], $prefix.'default_appearance' => ['sometimes', 'in:light,dark']];
        foreach (['public_address_ar', 'public_address_en', 'experience_ar', 'experience_en'] as $field) {
            $rules[$prefix.$field] = ['nullable', 'string', 'max:'.(str_starts_with($field, 'experience') ? 3000 : 255)];
        }
        foreach (['specializations', 'public_grade_levels'] as $field) {
            $rules[$prefix.$field] = ['sometimes', 'array', 'max:20'];
            $rules[$prefix.$field.'.*'] = ['array:ar,en'];
            foreach (['ar', 'en'] as $language) {
                $rules[$prefix.$field.'.*.'.$language] = ['required', 'string', 'max:120'];
            }
        }

        return $rules;
    }
}
