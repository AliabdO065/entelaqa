<?php

namespace App\Http\Requests;

use App\Policies\LearningResourcePolicy;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class LearningResourceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage', [LearningResourcePolicy::class, $this->route('adminTenant') ?? app(TenantContext::class)->get()]);
    }

    public function rules(): array
    {
        return ['title' => ['required', 'string', 'max:160'], 'description' => ['nullable', 'string', 'max:3000'],
            'file' => ['required', 'file', 'max:5120', 'extensions:pdf,jpg,jpeg,png,webp', 'mimes:pdf,jpg,jpeg,png,webp', 'mimetypes:application/pdf,image/jpeg,image/png,image/webp'],
            'tenant_id' => ['prohibited'], 'uploaded_by_user_id' => ['prohibited'], 'path' => ['prohibited']];
    }

    public function messages(): array
    {
        return ['file.mimes' => __('resources.file_type'), 'file.mimetypes' => __('resources.file_type'), 'file.extensions' => __('resources.file_type'),
            'file.file' => __('resources.file_type'), 'file.min' => __('resources.file_required'), 'file.uploaded' => __('resources.file_size'), 'file.max' => __('resources.file_size'),
            'file.required' => __('resources.file_required'), 'title.required' => __('resources.title_required'), 'title.max' => __('resources.title_length'), 'title.string' => __('resources.title_required'),
            'description.max' => __('resources.description_length'), 'description.string' => __('resources.description_length'), '*.prohibited' => __('resources.invalid')];
    }
}
