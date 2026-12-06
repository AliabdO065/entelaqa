<?php

use App\Support\TenantSchema as T;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        T::create('assessments', function (Blueprint $t): void {
            $t->unsignedBigInteger('group_id');
            $t->unsignedBigInteger('supersedes_assessment_id')->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->string('title_ar');
            $t->string('title_en');
            $t->text('instructions_ar')->nullable();
            $t->text('instructions_en')->nullable();
            $t->string('mode', 16)->default('online');
            $t->string('status', 32)->default('draft');
            $t->decimal('maximum_mark', 8, 2);
            $t->unsignedSmallInteger('duration_minutes')->nullable();
            $t->date('assessed_on')->nullable();
            $t->timestamp('opens_at')->nullable();
            $t->timestamp('closes_at')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamp('results_published_at')->nullable();
            $t->timestamp('answers_published_at')->nullable();
            $t->softDeletes();
            T::foreign($t, 'group_id', 'groups');
            T::foreign($t, 'supersedes_assessment_id', 'assessments');
            $t->index(['tenant_id', 'group_id', 'status', 'opens_at']);
            $t->index(['tenant_id', 'status', 'closes_at']);
            $t->unique(['tenant_id', 'id', 'mode']);
        });
        T::create('assessment_recipients', function (Blueprint $t): void {
            $t->unsignedBigInteger('assessment_id');
            $t->unsignedBigInteger('student_profile_id');
            $t->timestamp('assigned_at');
            $t->timestamp('revoked_at')->nullable();
            T::foreign($t, 'assessment_id', 'assessments');
            T::foreign($t, 'student_profile_id', 'student_profiles');
            $t->unique(['tenant_id', 'assessment_id', 'student_profile_id'], 'assessment_recipient_uq');
            $t->index(['tenant_id', 'student_profile_id', 'revoked_at'], 'assessment_recipient_student_ix');
        });
        T::create('questions', function (Blueprint $t): void {
            $t->unsignedBigInteger('assessment_id');
            $t->string('assessment_mode', 16)->default('online');
            $t->string('type', 32);
            $t->unsignedSmallInteger('position');
            $t->text('prompt_ar');
            $t->text('prompt_en');
            $t->decimal('maximum_mark', 8, 2);
            $t->text('grading_notes')->nullable();
            $t->foreign(['tenant_id', 'assessment_id', 'assessment_mode'], 'questions_online_assessment_fk')->references(['tenant_id', 'id', 'mode'])->on('assessments')->restrictOnDelete();
            $t->unique(['tenant_id', 'assessment_id', 'position']);
            $t->unique(['tenant_id', 'assessment_id', 'id', 'type'], 'question_assessment_type_uq');
            $t->unique(['tenant_id', 'id', 'type'], 'question_type_identity_uq');
        });
        T::create('question_options', function (Blueprint $t): void {
            $t->unsignedBigInteger('question_id');
            $t->string('question_type', 32)->default('mcq');
            $t->unsignedSmallInteger('position');
            $t->text('label_ar');
            $t->text('label_en');
            $t->boolean('is_correct')->default(false);
            $t->foreign(['tenant_id', 'question_id', 'question_type'], 'option_question_type_fk')->references(['tenant_id', 'id', 'type'])->on('questions')->restrictOnDelete();
            $t->unique(['tenant_id', 'question_id', 'position']);
            $t->unique(['tenant_id', 'question_id', 'id']);
        });
        T::create('assessment_attempts', function (Blueprint $t): void {
            $t->unsignedBigInteger('assessment_id');
            $t->string('assessment_mode', 16)->default('online');
            $t->unsignedBigInteger('student_profile_id');
            $t->unsignedSmallInteger('attempt_number')->default(1);
            $t->string('status', 32)->default('in_progress');
            $t->timestamp('started_at');
            $t->timestamp('deadline_at');
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('graded_at')->nullable();
            $t->foreign(['tenant_id', 'assessment_id', 'assessment_mode'], 'attempts_online_assessment_fk')->references(['tenant_id', 'id', 'mode'])->on('assessments')->restrictOnDelete();
            $t->foreign(['tenant_id', 'assessment_id', 'student_profile_id'], 'attempts_recipient_fk')->references(['tenant_id', 'assessment_id', 'student_profile_id'])->on('assessment_recipients')->restrictOnDelete();
            $t->unique(['tenant_id', 'assessment_id', 'student_profile_id', 'attempt_number'], 'attempt_number_uq');
            $t->unique(['tenant_id', 'assessment_id', 'id']);
            $t->unique(['tenant_id', 'assessment_id', 'student_profile_id', 'id'], 'attempt_identity_uq');
            $t->index(['tenant_id', 'student_profile_id', 'started_at'], 'attempt_student_start_ix');
            $t->index(['tenant_id', 'status', 'deadline_at']);
        });
        T::create('attempt_answers', function (Blueprint $t): void {
            $t->unsignedBigInteger('assessment_id');
            $t->unsignedBigInteger('assessment_attempt_id');
            $t->unsignedBigInteger('question_id');
            $t->string('question_type', 32)->default('mcq');
            $t->unsignedBigInteger('question_option_id')->nullable();
            $t->text('answer_text')->nullable();
            $t->decimal('awarded_mark', 8, 2)->nullable();
            $t->text('feedback')->nullable();
            $t->unsignedInteger('revision')->default(1);
            $t->timestamp('saved_at');
            $t->timestamp('graded_at')->nullable();
            $t->foreign(['tenant_id', 'assessment_id', 'assessment_attempt_id'], 'answers_attempt_assessment_fk')->references(['tenant_id', 'assessment_id', 'id'])->on('assessment_attempts')->restrictOnDelete();
            $t->foreign(['tenant_id', 'assessment_id', 'question_id', 'question_type'], 'answers_question_assessment_fk')->references(['tenant_id', 'assessment_id', 'id', 'type'])->on('questions')->restrictOnDelete();
            $t->foreign(['tenant_id', 'question_id', 'question_option_id'], 'answers_option_question_fk')->references(['tenant_id', 'question_id', 'id'])->on('question_options')->restrictOnDelete();
            $t->unique(['tenant_id', 'assessment_attempt_id', 'question_id'], 'attempt_question_answer_uq');
        });
        T::create('assessment_results', function (Blueprint $t): void {
            $t->unsignedBigInteger('assessment_id');
            $t->string('assessment_mode', 16);
            $t->unsignedBigInteger('student_profile_id');
            $t->unsignedBigInteger('assessment_attempt_id')->nullable();
            $t->decimal('mark', 8, 2);
            $t->text('feedback')->nullable();
            $t->timestamp('graded_at');
            $t->timestamp('published_at')->nullable();
            $t->unsignedBigInteger('graded_by_user_id')->nullable();
            $t->foreignId('graded_by_admin_id')->nullable()->constrained('platform_admins')->restrictOnDelete();
            $t->foreign(['tenant_id', 'assessment_id', 'assessment_mode'], 'results_assessment_mode_fk')->references(['tenant_id', 'id', 'mode'])->on('assessments')->restrictOnDelete();
            $t->foreign(['tenant_id', 'assessment_id', 'student_profile_id'], 'results_recipient_fk')->references(['tenant_id', 'assessment_id', 'student_profile_id'])->on('assessment_recipients')->restrictOnDelete();
            $t->foreign(['tenant_id', 'assessment_id', 'student_profile_id', 'assessment_attempt_id'], 'results_attempt_identity_fk')->references(['tenant_id', 'assessment_id', 'student_profile_id', 'id'])->on('assessment_attempts')->restrictOnDelete();
            T::owner($t, 'graded_by_user_id');
            $t->unique(['tenant_id', 'assessment_id', 'student_profile_id'], 'assessment_student_result_uq');
            $t->index(['tenant_id', 'student_profile_id', 'published_at'], 'result_student_release_ix');
        });
        T::values('assessments', 'mode', ['online', 'manual']);
        T::values('assessments', 'status', ['draft', 'scheduled', 'open', 'closed', 'archived']);
        T::values('questions', 'type', ['mcq', 'true_false', 'short_answer']);
        T::values('question_options', 'question_type', ['mcq', 'true_false']);
        T::values('assessment_results', 'graded_by_user_role', ['owner']);
        foreach (['questions', 'assessment_attempts'] as $name) {
            T::values($name, 'assessment_mode', ['online']);
        }
        T::values('assessment_attempts', 'status', ['in_progress', 'submitted', 'expired', 'graded']);
        foreach (['assessments', 'questions'] as $name) {
            T::check($name, $name.'_mark_ck', 'maximum_mark > 0');
        }
        T::check('assessments', 'assessments_schedule_ck', '(opens_at IS NULL AND closes_at IS NULL) OR (opens_at IS NOT NULL AND closes_at IS NOT NULL AND closes_at > opens_at)');
        T::check('assessments', 'assessments_duration_ck', "(mode = 'manual' AND duration_minutes IS NULL) OR (mode = 'online' AND duration_minutes > 0 AND duration_minutes IS NOT NULL)");
        T::check('assessments', 'assessments_answers_release_ck', 'answers_published_at IS NULL OR (results_published_at IS NOT NULL AND closes_at IS NOT NULL AND answers_published_at >= results_published_at AND answers_published_at >= closes_at)');
        T::check('assessment_attempts', 'attempts_dates_ck', 'deadline_at > started_at AND (submitted_at IS NULL OR submitted_at >= started_at)');
        T::check('assessment_attempts', 'attempts_number_ck', 'attempt_number = 1');
        T::check('attempt_answers', 'answers_shape_ck', "(question_type = 'short_answer' AND question_option_id IS NULL) OR (question_type IN ('mcq', 'true_false') AND answer_text IS NULL)");
        T::check('attempt_answers', 'answers_mark_ck', 'awarded_mark IS NULL OR awarded_mark >= 0');
        T::check('assessment_results', 'results_mark_ck', 'mark >= 0');
        T::check('assessment_results', 'results_source_ck', "(assessment_mode = 'manual' AND assessment_attempt_id IS NULL AND ((graded_by_user_id IS NULL) <> (graded_by_admin_id IS NULL))) OR (assessment_mode = 'online' AND assessment_attempt_id IS NOT NULL AND NOT (graded_by_user_id IS NOT NULL AND graded_by_admin_id IS NOT NULL))");
    }

    public function down(): void
    {
        foreach (['assessment_results', 'attempt_answers', 'assessment_attempts', 'question_options', 'questions', 'assessment_recipients', 'assessments'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
