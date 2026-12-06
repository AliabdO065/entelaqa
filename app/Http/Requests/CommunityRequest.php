<?php

namespace App\Http\Requests;

use App\Policies\AcademicPolicy;
use App\Support\CommunityContent;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class CommunityRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (in_array($this->route('communityOperation'), ['store', 'update'], true)) {
            $this->merge(CommunityContent::normalize($this->all()));
        }
    }

    public function authorize(): bool
    {
        $post = $this->route('communityPost');

        return $this->route('communityOperation') === 'respond' ? Gate::allows('respond', $post)
            : ($post ? Gate::allows('manage', $post) : Gate::allows('manage', [AcademicPolicy::class, $this->route('adminTenant') ?? app(TenantContext::class)->get()]));
    }

    public function rules(): array
    {
        $base = ['tenant_id' => ['prohibited'], 'student_profile_id' => ['prohibited'], 'user_id' => ['prohibited'], 'role' => ['prohibited'], 'published_at' => ['prohibited'], 'expected_revision' => ['required', 'integer', 'min:0']];
        if ($this->route('communityOperation') === 'respond') {
            return [...$base, 'status' => ['required', 'in:going,interested,declined']];
        }
        if ($this->route('communityOperation') === 'archive') {
            return [...$base, 'confirmed' => ['accepted']];
        }

        return [...$base, 'kind' => ['required', 'in:announcement,activity,poll,challenge'], 'status' => ['required', 'in:draft,published'],
            'title_ar' => ['required', 'string', 'max:160'], 'title_en' => ['nullable', 'string', 'max:160'],
            'body_ar' => ['required', 'string', 'max:5000'], 'body_en' => ['nullable', 'string', 'max:5000'],
            'location_ar' => ['nullable', 'string', 'max:200'], 'location_en' => ['nullable', 'string', 'max:200'],
            'starts_at' => ['required_if:kind,activity', 'nullable', 'date', 'regex:/Z$/', 'after:now'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'closes_at' => ['required_if:kind,poll,challenge', 'nullable', 'date', 'regex:/Z$/', 'after:now', 'before_or_equal:'.now()->addDays($this->input('kind') === 'challenge' ? 7 : 30)->toIso8601String()],
            'poll_options' => ['exclude_unless:kind,poll', 'required', 'array', 'min:2', 'max:6'],
            'poll_options.*.label_ar' => ['required', 'string', 'max:200', 'distinct:ignore_case'],
            'poll_options.*.label_en' => ['nullable', 'string', 'max:200', 'distinct:ignore_case']];
    }

    public function messages(): array
    {
        $messages = [];
        foreach (['required', 'required_if', 'prohibited', 'integer', 'min', 'max', 'in', 'string', 'date', 'regex', 'after', 'accepted', 'array', 'before_or_equal'] as $rule) {
            $messages['*.'.$rule] = __('community.invalid');
        }

        return [...$messages, 'poll_options.*.label_ar.distinct' => __('community.duplicate_ar'), 'poll_options.*.label_en.distinct' => __('community.duplicate_en')];
    }
}
