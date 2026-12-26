<?php

namespace Database\Seeders;

use App\Models\ActivityLog;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentRecipient;
use App\Models\AssessmentResult;
use App\Models\AttemptAnswer;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\ContactLead;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\Group;
use App\Models\PlatformActivityLog;
use App\Models\PlatformAdmin;
use App\Models\PlatformContactLead;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\SchoolYear;
use App\Models\SessionRosterEntry;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\TaskGroup;
use App\Models\TaskSubmission;
use App\Models\Tenant;
use App\Models\Term;
use App\Models\User;
use App\Support\AcademicStructure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Fictional records only. No known/shared login password is created or printed. */
class SampleDataSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new LogicException('Sample data is restricted to local/testing.');
        }
        if (Tenant::withTrashed()->exists() || User::withTrashed()->exists() || PlatformAdmin::withTrashed()->exists()) {
            throw new LogicException('Sample seeding requires empty identity tables; existing records are never overwritten.');
        }

        DB::transaction(function (): void {
            $admin = PlatformAdmin::factory()->create(['name_ar' => 'مسؤول تجريبي', 'name_en' => 'Fictional Platform Administrator', 'mobile' => '+9990000000001']);
            PlatformContactLead::factory()->create();
            PlatformActivityLog::factory()->create(['actor_admin_id' => $admin->id, 'action' => 'sample.schema.seeded']);

            foreach (['alpha', 'beta'] as $workspace) {
                $tenant = Tenant::factory()->create(['academic_structure' => ['preset' => 'school', 'layers' => AcademicStructure::PRESETS['school']], 'slug' => 'sample-'.$workspace, 'name_ar' => 'مساحة تعليمية خيالية '.$workspace, 'name_en' => 'Fictional '.$workspace.' Studio']);
                $owner = User::factory()->forTenant($tenant)->owner()->create(['name_ar' => 'معلّم تجريبي '.$workspace, 'name_en' => 'Fictional Teacher '.$workspace, 'mobile' => '+9990000000001']);
                $year = SchoolYear::factory()->forTenant($tenant)->create(['name_ar' => 'العام التجريبي ٢٠٢٦–٢٠٢٧', 'name_en' => 'Sample 2026–2027']);
                $term = Term::factory()->forTenant($tenant)->create(['school_year_id' => $year->id, 'name_ar' => 'الفصل الأول', 'name_en' => 'First Term']);
                $level = GradeLevel::factory()->forTenant($tenant)->create(['name_ar' => 'الثالث الثانوي', 'name_en' => 'Grade 12', 'code' => 'grade-12']);
                $subject = Subject::factory()->forTenant($tenant)->create(['name_ar' => 'الفيزياء', 'name_en' => 'Physics', 'code' => 'physics']);
                $groups = collect(['a', 'b'])->map(fn (string $suffix) => Group::factory()->forTenant($tenant)->create(['school_year_id' => $year->id, 'term_id' => $term->id, 'grade_level_id' => $level->id, 'subject_id' => $subject->id, 'name_ar' => 'مجموعة تجريبية '.$suffix, 'name_en' => 'Sample Group '.$suffix]));
                $students = collect([1, 2])->map(function (int $number) use ($tenant) {
                    $user = User::factory()->forTenant($tenant)->create(['name_ar' => 'طالب خيالي '.$number, 'name_en' => 'Fictional Learner '.$number, 'mobile' => '+999000000001'.$number]);

                    return StudentProfile::factory()->forTenant($tenant)->create(['user_id' => $user->id, 'slug' => 'learner-'.$number, 'reference' => 'ST-000'.$number]);
                });
                foreach ($students as $student) {
                    Enrollment::factory()->forTenant($tenant)->create(['group_id' => $groups[0]->id, 'student_profile_id' => $student->id]);
                }
                Enrollment::factory()->forTenant($tenant)->create(['group_id' => $groups[1]->id, 'student_profile_id' => $students[0]->id]);

                $session = ClassSession::factory()->forTenant($tenant)->create(['group_id' => $groups[0]->id, 'title_ar' => 'حصة تجريبية: المجال الكهربائي', 'title_en' => 'Sample: electric fields']);
                foreach ($students as $student) {
                    SessionRosterEntry::factory()->forTenant($tenant)->create(['class_session_id' => $session->id, 'student_profile_id' => $student->id]);
                    AttendanceRecord::factory()->forTenant($tenant)->create(['class_session_id' => $session->id, 'student_profile_id' => $student->id, 'marked_by_user_id' => $owner->id, 'status' => $student->is($students[0]) ? 'present' : 'excused']);
                }

                $exam = Assessment::factory()->forTenant($tenant)->published()->create(['group_id' => $groups[0]->id, 'maximum_mark' => '10.00', 'title_ar' => 'اختبار تجريبي', 'title_en' => 'Fictional Checkpoint']);
                $questions = collect([
                    ['type' => 'mcq', 'position' => 1, 'maximum_mark' => '5.00', 'prompt_ar' => 'ما وحدة قياس المجال الكهربائي؟', 'prompt_en' => 'What is the unit of electric field strength?'],
                    ['type' => 'true_false', 'position' => 2, 'maximum_mark' => '2.50', 'prompt_ar' => 'المجال الكهربائي كمية متجهة.', 'prompt_en' => 'Electric field is a vector quantity.'],
                    ['type' => 'short_answer', 'position' => 3, 'maximum_mark' => '2.50', 'prompt_ar' => 'فسّر اتجاه المجال الكهربائي.', 'prompt_en' => 'Explain the direction of an electric field.', 'grading_notes' => 'Sample private rubric; teacher review required.'],
                ])->map(fn (array $values) => Question::factory()->forTenant($tenant)->create(['assessment_id' => $exam->id, ...$values]));
                $correct = [];
                foreach ([$questions[0], $questions[1]] as $question) {
                    $labels = $question->type->value === 'mcq' ? [['نيوتن لكل كولوم', 'N/C'], ['كولوم', 'C'], ['أوم', 'Ohm'], ['ثانية', 'Second']] : [['صحيح', 'True'], ['خطأ', 'False']];
                    foreach ($labels as $position => [$ar, $en]) {
                        $option = QuestionOption::factory()->forTenant($tenant)->create(['question_id' => $question->id, 'position' => $position + 1, 'label_ar' => $ar, 'label_en' => $en, 'is_correct' => $position === 0]);
                        if ($position === 0) {
                            $correct[$question->id] = $option;
                        }
                    }
                }
                foreach ($students as $student) {
                    AssessmentRecipient::factory()->forTenant($tenant)->create(['assessment_id' => $exam->id, 'student_profile_id' => $student->id]);
                }
                $attempt = AssessmentAttempt::factory()->forTenant($tenant)->create(['assessment_id' => $exam->id, 'student_profile_id' => $students[0]->id, 'status' => 'graded', 'submitted_at' => '2026-11-09 10:20:00', 'graded_at' => '2026-11-09 11:00:00']);
                foreach ($questions as $index => $question) {
                    AttemptAnswer::factory()->forTenant($tenant)->create(['assessment_attempt_id' => $attempt->id, 'assessment_id' => $exam->id, 'question_id' => $question->id, 'question_option_id' => $correct[$question->id]->id ?? null, 'answer_text' => $index === 2 ? 'Fictional student explanation for teacher review.' : null, 'awarded_mark' => ['5.00', '2.50', '1.75'][$index], 'graded_at' => '2026-11-09 11:00:00']);
                }
                AssessmentResult::factory()->forTenant($tenant)->create(['assessment_id' => $exam->id, 'student_profile_id' => $students[0]->id, 'assessment_attempt_id' => $attempt->id, 'mark' => '9.25', 'graded_by_user_id' => $owner->id]);

                $manual = Assessment::factory()->forTenant($tenant)->manual()->create(['group_id' => $groups[0]->id, 'title_ar' => 'تقييم يدوي تجريبي', 'title_en' => 'Fictional Manual Review', 'maximum_mark' => '20.00']);
                AssessmentRecipient::factory()->forTenant($tenant)->create(['assessment_id' => $manual->id, 'student_profile_id' => $students[0]->id]);
                AssessmentResult::factory()->forTenant($tenant)->create(['assessment_id' => $manual->id, 'assessment_mode' => 'manual', 'student_profile_id' => $students[0]->id, 'assessment_attempt_id' => null, 'mark' => '18.75', 'graded_by_user_id' => $owner->id]);

                $task = Task::factory()->forTenant($tenant)->create(['title_ar' => 'مهمة منزلية تجريبية', 'title_en' => 'Fictional Practice', 'status' => 'published', 'published_at' => '2026-11-07 08:00:00']);
                foreach ($groups as $group) {
                    TaskGroup::factory()->forTenant($tenant)->create(['task_id' => $task->id, 'group_id' => $group->id]);
                }
                foreach ($students as $student) {
                    $assignment = TaskAssignment::factory()->forTenant($tenant)->create(['task_id' => $task->id, 'student_profile_id' => $student->id]);
                    TaskSubmission::factory()->forTenant($tenant)->create(['task_assignment_id' => $assignment->id]);
                }
                ContactLead::factory()->forTenant($tenant)->create();
                ActivityLog::factory()->forTenant($tenant)->create(['actor_user_id' => $owner->id, 'action' => 'sample.workspace.created']);
            }
        });
    }
}
