<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class EngagementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows(match ($this->route('engagementOperation')) {
            'vote' => 'vote', 'submit' => 'submitChallenge', default => 'manage',
        }, $this->route('communityPost'));
    }

    public function rules(): array
    {
        return ['tenant_id' => ['prohibited'], 'student_profile_id' => ['prohibited'], 'user_id' => ['prohibited'], 'role' => ['prohibited'],
            'expected_revision' => ['required', 'integer', 'min:0'], ...match ($this->route('engagementOperation')) {
                'vote' => ['poll_option_id' => ['required', 'integer', 'min:1']],
                'submit' => ['answer_text' => ['required', 'string', 'max:2000'], 'confirmed' => ['accepted']],
                default => ['status' => ['required', 'in:completed,needs_work'], 'feedback' => ['nullable', 'string', 'max:1000']],
            }];
    }
}
