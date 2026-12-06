<?php

namespace App\Actions;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\PlatformAdmin;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Support\InstructorAccess;
use App\Support\Marks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class TakeAssessment
{
    public function available(Assessment $exam): bool
    {
        return $exam->mode->value === 'online' && $exam->published_at?->lte(now()) && in_array($exam->status->value, ['scheduled', 'open'], true)
            && $exam->opens_at?->lte(now()) && $exam->closes_at?->gt(now());
    }

    public function run(User|PlatformAdmin $actor, Assessment $exam, string $op, array $data, ?AssessmentAttempt $attempt = null): array
    {
        return DB::transaction(function () use ($actor, $exam, $op, $data, $attempt) {
            // Student writes share lifecycle gates; only this student's work is serialized.
            // Staff grading still changes exam-wide publication state and needs exclusive gates.
            $tenantQuery = Tenant::withTrashed()->whereKey($exam->tenant_id);
            $op === 'grade' ? $tenantQuery->lockForUpdate() : $tenantQuery->sharedLock();
            $tenantQuery->firstOrFail();
            $examQuery = Assessment::forTenant($exam->tenant_id)->whereKey($exam->id);
            $op === 'grade' ? $examQuery->lockForUpdate() : $examQuery->sharedLock();
            $exam = $examQuery->firstOrFail();
            $student = $op !== 'grade' && $actor instanceof User
                ? StudentProfile::forTenant($exam->tenant_id)->where('user_id', $actor->id)->lockForUpdate()->first()
                : null;
            // Establish the consistent-read snapshot only after the per-student lock.
            $actor = InstructorAccess::refreshActor($actor);
            Gate::forUser($actor)->authorize($op === 'grade' ? 'manage' : 'view', $exam);
            if ($op === 'start') {
                $this->ensure($actor instanceof User && $actor->role->value === 'student' && $student !== null && $this->available($exam), 'closed');
                // The student row serializes starts; avoid locking an empty attempt-index gap shared by other students.
                $active = $exam->attempts()->where('student_profile_id', $student->id)->where('status', 'in_progress')->first();
                $expiredAttempt = null;
                if ($active && $active->deadline_at->lte(now())) {
                    $this->finish($exam, $active, true, $actor);
                    $expiredAttempt = $active;
                    $active = null;
                }
                if ($active) {
                    return ['id' => $active->id, 'saved' => true];
                }
                $number = (int) $exam->attempts()->where('student_profile_id', $student->id)->max('attempt_number') + 1;
                if ($expiredAttempt && $number > $exam->allowed_attempts) {
                    return ['id' => $expiredAttempt->id, 'saved' => true, 'finished' => true];
                }
                $this->ensure($number <= $exam->allowed_attempts, 'attempts');
                $attempt = (new AssessmentAttempt)->forceFill(['tenant_id' => $exam->tenant_id, 'assessment_id' => $exam->id, 'student_profile_id' => $student->id,
                    'attempt_number' => $number, 'status' => 'in_progress', 'started_at' => now(), 'deadline_at' => now()->addMinutes($exam->duration_minutes)->min($exam->closes_at), 'save_revision' => 0]);
                $attempt->save();
                ManageAssessments::audit($actor, $exam, 'assessment.started', $attempt->id);

                return ['id' => $attempt->id, 'saved' => true];
            }
            $attempt = AssessmentAttempt::forTenant($exam->tenant_id)->where('assessment_id', $exam->id)->whereKey($attempt?->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('attempt', [$exam, $attempt]);
            if ($op === 'grade') {
                return $this->grade($actor, $exam, $attempt, $data);
            }
            $this->ensure($actor instanceof User && $actor->role->value === 'student', 'closed');
            if ($attempt->status->value !== 'in_progress') {
                return ['saved' => true, 'finished' => true, 'revision' => $attempt->save_revision];
            }
            if (! $this->available($exam) || $attempt->deadline_at->lte(now())) {
                $this->finish($exam, $attempt, true, $actor);

                return ['saved' => true, 'finished' => true, 'expired' => true, 'revision' => $attempt->save_revision];
            }
            abort_if($attempt->save_revision !== (int) $data['expected_revision'], 409, __('assessments.conflict'));
            $questions = $exam->questions()->with('options')->get()->keyBy('id');
            foreach ($data['answers'] as $answer) {
                $q = $questions->get($answer['question_id']);
                $this->ensure($q !== null, 'invalid');
                $option = $answer['question_option_id'] ?? null;
                $text = $answer['answer_text'] ?? null;
                $this->ensure($q->type->value === 'short_answer' ? $option === null : ($text === null && ($option === null || $q->options->contains('id', $option))), 'invalid');
                $row = $attempt->answers()->firstOrNew(['question_id' => $q->id]);
                $row->forceFill(['tenant_id' => $exam->tenant_id, 'assessment_id' => $exam->id, 'assessment_attempt_id' => $attempt->id, 'question_type' => $q->type->value,
                    'question_option_id' => $option, 'answer_text' => $text, 'saved_at' => now(), 'revision' => ($row->exists ? $row->revision : 0) + 1])->save();
            }
            $attempt->increment('save_revision');
            if ($op === 'submit') {
                $this->finish($exam, $attempt, false, $actor);
            }

            return ['saved' => true, 'finished' => $op === 'submit', 'revision' => $attempt->save_revision];
        });
    }

    /** Called under a tenant/exam lock by explicit actions or the scheduler, never from a GET. */
    public function expire(Assessment $exam, bool $all = false): void
    {
        $exam->attempts()->where('status', 'in_progress')->when(! $all, fn ($q) => $q->where('deadline_at', '<=', now()))->orderBy('id')->chunkById(100, function ($rows) use ($exam) {
            foreach ($rows as $attempt) {
                $this->finish($exam, $attempt, true, null);
            }
        });
    }

    private function finish(Assessment $exam, AssessmentAttempt $attempt, bool $expired, User|PlatformAdmin|null $actor): void
    {
        if ($attempt->status->value !== 'in_progress') {
            return;
        }
        $pending = false;
        foreach ($exam->questions()->with('options')->get() as $q) {
            $answer = $attempt->answers()->firstOrNew(['question_id' => $q->id]);
            $answer->forceFill(['tenant_id' => $exam->tenant_id, 'assessment_id' => $exam->id, 'assessment_attempt_id' => $attempt->id, 'question_type' => $q->type->value]);
            if (! $answer->exists) {
                $answer->forceFill(['saved_at' => now()]);
            }
            $written = $q->type->value === 'short_answer' && trim($answer->answer_text ?? '') !== '';
            $mark = $written ? null : ($q->type->value !== 'short_answer' && $q->options->contains(fn ($o) => $o->id === $answer->question_option_id && $o->is_correct) ? $q->maximum_mark : '0.00');
            $answer->forceFill(['awarded_mark' => $mark, 'graded_at' => $written ? null : now()])->save();
            $pending = $pending || $written;
        }
        $attempt->forceFill(['status' => $pending ? ($expired ? 'expired' : 'submitted') : 'graded', 'submitted_at' => now(), 'graded_at' => $pending ? null : now()])->save();
        if (! $pending) {
            $this->best($exam, $attempt->student_profile_id);
        }
        ManageAssessments::audit($actor, $exam, $actor ? 'assessment.submitted' : 'system.assessment.expired', $attempt->id);
    }

    private function grade(User|PlatformAdmin $actor, Assessment $exam, AssessmentAttempt $attempt, array $data): array
    {
        $this->ensure($attempt->submitted_at !== null && $exam->status->value !== 'archived', 'review');
        abort_if($attempt->save_revision !== (int) $data['expected_revision'], 409, __('assessments.conflict'));
        $answers = $attempt->answers()->where('question_type', 'short_answer')->with('question')->get()->keyBy('question_id');
        $this->ensure(count($data['grades']) === $answers->count(), 'review');
        foreach ($data['grades'] as $grade) {
            $answer = $answers->get($grade['question_id']);
            $this->ensure($answer !== null && Marks::units($grade['mark']) <= Marks::units($answer->question->maximum_mark), 'score');
            $answer->forceFill(['awarded_mark' => $grade['mark'], 'feedback' => $grade['feedback'] ?? null, 'graded_at' => now()])->save();
        }
        $attempt->forceFill(['status' => 'graded', 'graded_at' => now(), 'save_revision' => $attempt->save_revision + 1])->save();
        $exam->forceFill(['results_published_at' => null, 'answers_published_at' => null])->save();
        $exam->results()->update(['published_at' => null]);
        $this->best($exam, $attempt->student_profile_id, $actor);
        ManageAssessments::audit($actor, $exam, 'assessment.graded', $attempt->id);

        return ['saved' => true, 'revision' => $attempt->save_revision];
    }

    private function best(Assessment $exam, int $studentId, User|PlatformAdmin|null $grader = null): void
    {
        $best = null;
        $score = -1;
        foreach ($exam->attempts()->where('student_profile_id', $studentId)->whereNotNull('graded_at')->withSum('answers', 'awarded_mark')->orderBy('attempt_number')->get() as $candidate) {
            $units = Marks::units((string) ($candidate->answers_sum_awarded_mark ?? '0.00'));
            if ($units > $score) {
                $best = $candidate;
                $score = $units;
            }
        }
        if (! $best) {
            return;
        }
        $result = $exam->results()->firstOrNew(['student_profile_id' => $studentId]);
        $result->forceFill(['tenant_id' => $exam->tenant_id, 'assessment_id' => $exam->id, 'assessment_mode' => 'online', 'assessment_attempt_id' => $best->id,
            'mark' => Marks::decimal($score), 'graded_at' => now(), 'published_at' => null,
            'graded_by_user_id' => $grader instanceof User ? $grader->id : null, 'graded_by_admin_id' => $grader instanceof PlatformAdmin ? $grader->id : null])->save();
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['assessment' => __('assessments.'.$message)]);
        }
    }
}
