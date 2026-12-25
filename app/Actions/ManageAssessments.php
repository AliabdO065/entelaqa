<?php

namespace App\Actions;

use App\Models\ActivityLog;
use App\Models\Assessment;
use App\Models\AssessmentGroup;
use App\Models\AssessmentRecipient;
use App\Models\Group;
use App\Models\PlatformAdmin;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\AcademicPolicy;
use App\Support\InstructorAccess;
use App\Support\Marks;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ManageAssessments
{
    public function run(User|PlatformAdmin $actor, Tenant $tenant, string $op, array $data, ?Assessment $exam = null): Assessment
    {
        return DB::transaction(function () use ($actor, $tenant, $op, $data, $exam) {
            $tenant = Tenant::withTrashed()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            Gate::forUser(InstructorAccess::refreshActor($actor))->authorize('manage', [AcademicPolicy::class, $tenant]);
            InstructorAccess::targets(InstructorAccess::refreshActor($actor), $tenant, $data);
            if ($exam) {
                $exam = Assessment::forTenant($tenant)->whereKey($exam->id)->lockForUpdate()->firstOrFail();
                Gate::forUser(InstructorAccess::refreshActor($actor))->authorize('manage', $exam);
            }
            if (in_array($op, ['store', 'update'], true)) {
                $exam = $this->save($tenant, $exam, $data);
                if ($actor instanceof User && $op === 'store') {
                    $exam->forceFill(['assigned_teacher_user_id' => $actor->id, 'assigned_teacher_user_role' => $actor->role->value])->save();
                }
            } elseif ($op === 'publish') {
                $this->publish($tenant, $exam);
            } elseif ($op === 'revise') {
                $exam = $this->revise($exam);
            } elseif ($op === 'close') {
                $this->ensure($exam->published_at !== null, 'locked');
                $exam->forceFill(['status' => 'closed', 'answers_published_at' => null])->save();
                app(TakeAssessment::class)->expire($exam, true);
            } elseif ($op === 'archive') {
                app(TakeAssessment::class)->expire($exam, true);
                $exam->forceFill(['status' => 'archived', 'results_published_at' => null, 'answers_published_at' => null])->save();
            } elseif ($op === 'release' || $op === 'hide') {
                $release = $op === 'release';
                if ($release) {
                    $this->ensure($exam->published_at && $exam->status->value !== 'archived', 'release');
                    if ($exam->mode->value === 'online') {
                        $this->ensure($exam->status->value === 'closed' || $exam->closes_at?->lte(now()), 'release');
                        app(TakeAssessment::class)->expire($exam, true);
                        $this->ensure(! $exam->attempts()->whereNull('graded_at')->exists(), 'release');
                    }
                }
                $exam->forceFill(['results_published_at' => $release ? now() : null, 'answers_published_at' => null])->save();
                $exam->results()->update(['published_at' => $release ? now() : null]);
            } elseif ($op === 'manual') {
                $this->ensure($exam->mode->value === 'manual' && $exam->published_at && $exam->status->value !== 'archived', 'locked');
                abort_if($exam->edit_revision !== (int) $data['expected_revision'], 409, __('assessments.conflict'));
                $this->ensure(Marks::units($data['mark']) <= Marks::units($exam->maximum_mark), 'score');
                $recipient = $exam->recipients()->forTenant($tenant)->whereNull('revoked_at')->where('student_profile_id', $data['student_id'])->first();
                $this->ensure($recipient !== null, 'recipients');
                $result = $exam->results()->forTenant($tenant)->firstOrNew(['student_profile_id' => $recipient->student_profile_id]);
                $result->forceFill(['tenant_id' => $tenant->id, 'assessment_id' => $exam->id, 'assessment_mode' => 'manual', 'mark' => $data['mark'], 'feedback' => $data['feedback'] ?? null,
                    'graded_at' => now(), 'published_at' => null, 'graded_by_user_id' => $actor instanceof User ? $actor->id : null, 'graded_by_admin_id' => $actor instanceof PlatformAdmin ? $actor->id : null])->save();
                // A correction hides the entire report until staff explicitly republish.
                $exam->forceFill(['results_published_at' => null, 'answers_published_at' => null])->save();
                $exam->results()->update(['published_at' => null]);
            }
            $exam->increment('edit_revision');
            self::audit($actor, $exam, 'assessment.'.$op);

            return $exam->fresh();
        });
    }

    private function save(Tenant $tenant, ?Assessment $exam, array $data): Assessment
    {
        if ($exam) {
            $this->ensure(! $exam->published_at && ! $exam->attempts()->exists(), 'locked');
            abort_if($exam->edit_revision !== (int) ($data['edit_revision'] ?? 0), 409, __('assessments.conflict'));
        }
        // The main group is optional; when given it must be an active group of this workspace.
        $group = filled($data['group_id'] ?? null) ? Group::forTenant($tenant)->whereKey($data['group_id'])->where('status', 'active')->first() : null;
        $this->ensure((! filled($data['group_id'] ?? null) || $group !== null) && Marks::units($data['maximum_mark']) > 0, 'invalid');
        if ($data['mode'] === 'online') {
            $this->ensure(! empty($data['duration_minutes']) && ! empty($data['opens_at']) && ! empty($data['closes_at']), 'invalid');
        }
        $groups = Group::forTenant($tenant)->whereIn('id', $data['group_ids'])->where('status', 'active')->pluck('id');
        $students = StudentProfile::forTenant($tenant)->whereIn('id', $data['student_ids'])->whereHas('user', fn ($q) => $q->whereNull('deleted_at')->where('status', 'active'))->pluck('id');
        $this->ensure($groups->count() === count($data['group_ids']) && $students->count() === count($data['student_ids']), 'recipients');
        $questions = $data['mode'] === 'online' ? $data['questions'] : [];
        foreach ($questions as $q) {
            $this->ensure(Marks::units($q['maximum_mark']) > 0, 'questions');
            $count = count($q['options']);
            $this->ensure($q['type'] === 'short_answer' ? $count === 0 : ($count >= 2 && ($q['type'] !== 'true_false' || $count === 2) && collect($q['options'])->where('is_correct', true)->count() === 1), 'questions');
        }
        if ($exam) {
            foreach ($exam->questions()->get() as $q) {
                $q->options()->delete();
                $q->delete();
            }
            $exam->assignedGroups()->delete();
            $exam->recipients()->delete();
        }
        $exam ??= new Assessment;
        $exam->forceFill(['tenant_id' => $tenant->id, 'group_id' => $group?->id, 'title_ar' => $data['title_ar'], 'title_en' => $data['title_en'],
            'instructions_ar' => $data['instructions_ar'] ?? null, 'instructions_en' => $data['instructions_en'] ?? null, 'mode' => $data['mode'], 'status' => 'draft',
            'maximum_mark' => $data['maximum_mark'], 'duration_minutes' => $data['mode'] === 'online' ? $data['duration_minutes'] : null,
            'allowed_attempts' => $data['mode'] === 'online' ? $data['allowed_attempts'] : 1,
            'opens_at' => empty($data['opens_at']) ? null : CarbonImmutable::parse($data['opens_at'])->utc(),
            'closes_at' => empty($data['closes_at']) ? null : CarbonImmutable::parse($data['closes_at'])->utc()])->save();
        foreach ($groups as $id) {
            (new AssessmentGroup)->forceFill(['tenant_id' => $tenant->id, 'assessment_id' => $exam->id, 'group_id' => $id])->save();
        }
        foreach ($students as $id) {
            (new AssessmentRecipient)->forceFill(['tenant_id' => $tenant->id, 'assessment_id' => $exam->id, 'student_profile_id' => $id, 'assigned_at' => now()])->save();
        }
        foreach ($questions as $index => $q) {
            $question = (new Question)->forceFill(['tenant_id' => $tenant->id, 'assessment_id' => $exam->id, 'type' => $q['type'], 'position' => $index + 1,
                'prompt_ar' => $q['prompt_ar'], 'prompt_en' => $q['prompt_en'], 'maximum_mark' => $q['maximum_mark']]);
            $question->save();
            foreach ($q['options'] as $position => $o) {
                (new QuestionOption)->forceFill(['tenant_id' => $tenant->id, 'question_id' => $question->id, 'question_type' => $q['type'], 'position' => $position + 1,
                    'label_ar' => $o['label_ar'], 'label_en' => $o['label_en'], 'is_correct' => $o['is_correct']])->save();
            }
        }

        return $exam;
    }

    private function publish(Tenant $tenant, Assessment $exam): void
    {
        $this->ensure(! $exam->published_at && $exam->status->value === 'draft', 'locked');
        $this->ensure(trim($exam->instructions_ar ?? '') !== '' && trim($exam->instructions_en ?? '') !== '', 'invalid');
        if ($exam->mode->value === 'online') {
            $questions = $exam->questions()->with('options')->get();
            $this->ensure($questions->isNotEmpty() && $questions->sum(fn ($q) => Marks::units($q->maximum_mark)) === Marks::units($exam->maximum_mark), 'questions');
            foreach ($questions as $q) {
                $this->ensure($q->type->value === 'short_answer' || $q->options->where('is_correct', true)->count() === 1, 'questions');
            }
            $this->ensure($exam->opens_at && $exam->closes_at?->isFuture(), 'closed');
        }
        $groupIds = $exam->assignedGroups()->pluck('group_id');
        $this->ensure(Group::forTenant($tenant)->whereIn('id', $groupIds)->where('status', 'active')->count() === $groupIds->count(), 'recipients');
        $ids = StudentProfile::forTenant($tenant)->whereHas('user', fn ($q) => $q->whereNull('deleted_at')->where('status', 'active'))
            ->where(fn ($q) => $q->whereHas('enrollments', fn ($e) => $e->whereIn('group_id', $groupIds)->whereNull('left_at'))
                ->orWhereHas('assessmentRecipients', fn ($r) => $r->where('assessment_id', $exam->id)->whereNull('revoked_at')))->limit(1001)->pluck('id');
        $this->ensure($ids->isNotEmpty() && $ids->count() <= 1000, 'recipients');
        $exam->recipients()->whereNotIn('student_profile_id', $ids)->delete();
        $existing = $exam->recipients()->pluck('student_profile_id')->all();
        foreach (array_chunk(array_diff($ids->all(), $existing), 200) as $chunk) {
            DB::table('assessment_recipients')->insert(array_map(fn ($id) => ['tenant_id' => $tenant->id, 'assessment_id' => $exam->id,
                'student_profile_id' => $id, 'assigned_at' => now(), 'created_at' => now(), 'updated_at' => now()], $chunk));
        }
        $exam->forceFill(['published_at' => now(), 'status' => $exam->mode->value === 'manual' ? 'open' : 'scheduled'])->save();
    }

    private function revise(Assessment $exam): Assessment
    {
        $this->ensure($exam->published_at !== null, 'locked');
        $copy = $exam->replicate(['published_at', 'results_published_at', 'answers_published_at', 'deleted_at']);
        $copy->forceFill(['status' => 'draft', 'supersedes_assessment_id' => $exam->id, 'version' => $exam->version + 1, 'edit_revision' => 1])->save();
        foreach ($exam->assignedGroups()->get() as $g) {
            (new AssessmentGroup)->forceFill(['tenant_id' => $copy->tenant_id, 'assessment_id' => $copy->id, 'group_id' => $g->group_id])->save();
        }
        foreach ($exam->questions()->with('options')->get() as $q) {
            $question = $q->replicate();
            $question->assessment_id = $copy->id;
            $question->save();
            foreach ($q->options as $o) {
                $option = $o->replicate();
                $option->question_id = $question->id;
                $option->save();
            }
        }
        foreach ($exam->recipients()->whereNull('revoked_at')->get() as $r) {
            (new AssessmentRecipient)->forceFill(['tenant_id' => $copy->tenant_id, 'assessment_id' => $copy->id, 'student_profile_id' => $r->student_profile_id, 'assigned_at' => now()])->save();
        }

        return $copy;
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['assessment' => __('assessments.'.$message)]);
        }
    }

    public static function audit(User|PlatformAdmin|null $actor, Assessment $exam, string $action, ?int $attempt = null): void
    {
        (new ActivityLog)->forceFill(['tenant_id' => $exam->tenant_id, 'actor_user_id' => $actor instanceof User ? $actor->id : null,
            'actor_admin_id' => $actor instanceof PlatformAdmin ? $actor->id : null, 'action' => $action,
            'subject_type' => $attempt ? 'assessment_attempt' : 'assessment', 'subject_id' => $attempt ?? $exam->id, 'occurred_at' => now()])->save();
    }
}
