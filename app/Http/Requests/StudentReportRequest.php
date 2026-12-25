<?php

namespace App\Http\Requests;

use App\Policies\StudentReportPolicy;
use App\Support\PrivateUploadLimit;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StudentReportRequest extends FormRequest
{
    public function tenant()
    {
        return $this->route('adminTenant') ?? app(TenantContext::class)->get();
    }

    public function authorize(): bool
    {
        return Gate::allows('manage', [StudentReportPolicy::class, $this->tenant()]);
    }

    public function rules(): array
    {
        return ['student_profile_id' => ['required', 'integer', Rule::exists('student_profiles', 'id')->where('tenant_id', $this->tenant()->id)->whereNull('deleted_at')], 'title' => ['required', 'string', 'max:160'], 'reported_on' => ['required', 'date_format:Y-m-d'], 'file' => ['required', 'file', 'max:'.(int) (PrivateUploadLimit::configured() / 1024), 'extensions:pdf,jpg,jpeg,png,webp', 'mimes:pdf,jpg,jpeg,png,webp', 'mimetypes:application/pdf,image/jpeg,image/png,image/webp'], 'tenant_id' => ['prohibited'], 'path' => ['prohibited'], 'uploaded_by_user_id' => ['prohibited'], 'uploaded_by_admin_id' => ['prohibited']];
    }

    public function messages(): array
    {
        return ['file.*' => __('resources.file_type'), '*.required' => __('academic.required'), '*.exists' => __('academic.invalid'), '*.prohibited' => __('academic.invalid')];
    }
}
