<?php

namespace App\Http\Requests;

use App\Policies\AttendancePolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class AttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->route('attendanceOperation') === 'rotate') {
            return Gate::allows('update', $this->route('managedStudent'));
        }

        return Gate::allows('manage', [AttendancePolicy::class, $this->route('attendanceSession')]);
    }

    public function rules(): array
    {
        $rules = ['tenant_id' => ['prohibited'], 'role' => ['prohibited'], 'marked_by_user_id' => ['prohibited'], 'marked_by_admin_id' => ['prohibited'], 'source' => ['prohibited'], 'marked_at' => ['prohibited']];

        return match ($this->route('attendanceOperation')) {
            'lookup' => [...$rules, 'payload' => ['required_without:student_id', 'prohibits:student_id', 'nullable', 'string', 'max:1024'], 'student_id' => ['required_without:payload', 'nullable', 'integer', 'min:1']],
            'confirm' => [...$rules, 'ticket' => ['required', 'string', 'max:4000'], 'status' => ['required', 'in:present,absent,late,excused'], 'confirmed' => ['accepted'], 'verified' => ['accepted']],
            'correct' => [...$rules, 'status' => ['required', 'in:present,absent,late,excused'], 'expected_revision' => ['required', 'integer', 'min:1'], 'reason' => ['required', 'string', 'max:1000'], 'confirmed' => ['accepted']],
            default => [...$rules, 'confirmed' => ['accepted']],
        };
    }

    public function messages(): array
    {
        return ['*.required' => __('attendance.required'), '*.required_without' => __('attendance.required'), '*.accepted' => __('attendance.confirmed'),
            '*.prohibited' => __('attendance.invalid'), '*.prohibits' => __('attendance.invalid'), '*.integer' => __('attendance.invalid'), '*.min' => __('attendance.invalid'),
            '*.in' => __('attendance.invalid'), '*.string' => __('attendance.invalid'), '*.max' => __('attendance.invalid'), 'reason.required' => __('attendance.reason')];
    }
}
