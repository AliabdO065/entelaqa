<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Validation for a student's own study tools; authorization is enforced by StudyController and ManageStudy. */
class StudyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = ['nullable', 'integer', 'min:1'];
        $subject = ['nullable', 'string', 'max:80'];

        return match ($this->route('studyOperation')) {
            'item-save' => ['id' => $id, 'kind' => ['required', 'in:goal,task,exam'], 'title' => ['required', 'string', 'max:190'],
                'subject' => $subject, 'due_on' => ['nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01']],
            'item-toggle', 'item-delete', 'card-delete', 'note-delete', 'grade-delete' => ['id' => ['required', 'integer', 'min:1']],
            'session-log' => ['client_key' => ['required', 'uuid'], 'subject' => $subject, 'minutes' => ['required', 'integer', 'min:1', 'max:180']],
            'card-save' => ['id' => $id, 'deck' => ['required', 'string', 'max:80'], 'front' => ['required', 'string', 'max:500'], 'back' => ['required', 'string', 'max:1000']],
            'card-review' => ['id' => ['required', 'integer', 'min:1'], 'known' => ['required', 'boolean']],
            'note-save' => ['id' => $id, 'revision' => ['required_with:id', 'nullable', 'integer', 'min:1'], 'subject' => $subject,
                'title' => ['required', 'string', 'max:190'], 'body' => ['required', 'string', 'max:20000']],
            'grade-save' => ['id' => $id, 'subject' => ['required', 'string', 'max:80'], 'title' => ['required', 'string', 'max:190'],
                'score' => ['required', 'decimal:0,2', 'min:0', 'max:999999'], 'max_score' => ['required', 'decimal:0,2', 'gt:0', 'max:999999', 'gte:score'],
                'taken_on' => ['nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01']],
            default => ['operation' => ['prohibited']],
        };
    }

    public function messages(): array
    {
        return ['score.*' => __('study.score'), 'max_score.*' => __('study.max_score'), 'minutes.*' => __('study.minutes'), 'revision.*' => __('study.stale'),
            '*.required' => __('study.required'), '*.max' => __('study.long'), '*.date_format' => __('study.date'), '*.after' => __('study.date'), '*.before' => __('study.date'), '*.*' => __('study.invalid')];
    }
}
