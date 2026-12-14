<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\OptionalEnglish;
use App\Models\SiteSetting;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SiteSettingRequest extends FormRequest
{
    use OptionalEnglish;

    public function authorize(): bool
    {
        return Gate::allows('update', SiteSetting::class);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('subjects'))) {
            $this->merge(['subjects' => json_decode($this->input('subjects'), true)]);
        }
        if ($this->filled('public_contact_phone')) {
            $this->merge(['public_contact_phone' => PhoneNumber::normalize($this->input('public_contact_phone')) ?? 'invalid']);
        }
    }

    public function rules(): array
    {
        $rules = ['public_contact_phone' => ['nullable', 'regex:/\A\+[1-9][0-9]{7,14}\z/'], 'public_contact_email' => ['nullable', 'email', 'max:254'],
            'brand_color' => ['required', 'in:indigo,emerald'], 'default_appearance' => ['required', 'in:light,dark'], 'revision' => ['required', 'integer', 'min:1'],
            'subjects' => ['present', 'array', 'max:20'], 'subjects.*' => ['array:ar,en'], 'subjects.*.ar' => ['required', 'string', 'max:120'], 'subjects.*.en' => ['nullable', 'string', 'max:120'],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=1600,max_height=1600'], 'remove_photo' => ['sometimes', 'boolean'],
            'photo_path' => ['prohibited'], 'tenant_id' => ['prohibited'], 'role' => ['prohibited']];
        foreach (['ar', 'en'] as $locale) {
            foreach (['name' => 120, 'subtitle' => 200, 'bio' => 3000] as $field => $max) {
                $rules[$field.'_'.$locale] = [$locale === 'ar' ? 'required' : 'nullable', 'string', 'max:'.$max];
            } $rules['public_address_'.$locale] = ['nullable', 'string', 'max:255'];
        }

        return $rules;
    }

    public function messages(): array
    {
        $r = [];
        foreach (['required', 'max', 'min', 'in', 'string', 'integer', 'array', 'boolean', 'prohibited'] as $rule) {
            $r['*.'.$rule] = __('inquiries.'.($rule === 'required' ? 'required' : 'invalid'));
        }

        return [...$r, 'public_contact_phone.regex' => __('inquiries.phone'), 'public_contact_email.email' => __('inquiries.email'), 'photo.*' => __('inquiries.upload')];
    }
}
