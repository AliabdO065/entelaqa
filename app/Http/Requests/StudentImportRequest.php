<?php

namespace App\Http\Requests;

class StudentImportRequest extends StudentRequest
{
    public function messages(): array
    {
        return [...parent::messages(), 'file.*' => __('student.csv')];
    }

    public function rules(): array
    {
        return ['file' => ['required', 'file', 'max:512'], 'preview_token' => ['nullable', 'string', 'max:3000'],
            'confirmed' => ['sometimes', 'accepted'], 'tenant_id' => ['prohibited'], 'role' => ['prohibited']];
    }
}
