<?php

namespace Database\Seeders;

use App\Actions\ManageEnrollments;
use App\Models\Assessment;
use App\Models\AssessmentRecipient;
use App\Models\AssessmentResult;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\GradeLevel;
use App\Models\Group;
use App\Models\PlatformAdmin;
use App\Models\Portfolio;
use App\Models\SchoolYear;
use App\Models\SessionRosterEntry;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\Tenant;
use App\Models\Term;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use LogicException;

/** Explicit local-only fictional showcase. Never called by DatabaseSeeder. */
class LocalShowcaseSeeder extends Seeder
{
    public function run(?string $onlyWorkspace = null): void
    {
        if (! app()->environment('local') || config('database.default') !== 'mysql' || config('database.connections.mysql.database') !== 'othtas' || config('database.connections.mysql.host') !== '127.0.0.1' || (int) config('database.connections.mysql.port') !== 3307 || getenv('ATHAR_LOCAL_SHOWCASE') !== '1') {
            throw new LogicException('Explicit local othtas showcase selection required.');
        }
        if ($onlyWorkspace !== null && ($onlyWorkspace !== 'quran-studio' || getenv('ATHAR_LOCAL_ADD_QURAN') !== '1' || Tenant::withTrashed()->whereSlug($onlyWorkspace)->exists())) {
            throw new LogicException('Only the explicitly requested missing Quran workspace can be added.');
        }
        if ($onlyWorkspace === null && (Tenant::withTrashed()->exists() || User::withTrashed()->exists() || PlatformAdmin::withTrashed()->exists())) {
            throw new LogicException('Refusing to overwrite existing accounts.');
        }
        DB::transaction(function () use ($onlyWorkspace): void {
            $password = Hash::make('123');
            if ($onlyWorkspace === null) {
                PlatformAdmin::factory()->create(['name_ar' => 'مدير المنصّة التجريبية', 'name_en' => 'Fictional Platform Admin', 'mobile' => '+9990000000001', 'password' => $password, 'must_change_password' => false]);
            }
            DB::table('site_settings')->updateOrInsert(['id' => 1], ['name_ar' => 'انطلاقة', 'name_en' => 'Entelaqa', 'subtitle_ar' => 'مساحة لتجربة التعليم', 'subtitle_en' => 'A learning showcase', 'bio_ar' => 'كل الأسماء والمحتوى في هذه النسخة بيانات وهمية للاختبار.', 'bio_en' => 'All identities and content are fictional test data.', 'created_at' => now(), 'updated_at' => now()]);
            $teachers = [['physics-studio', 'علي عبدالنبي', 'Ali Abdelnaby', 'البرمجة والحاسب الآلي', 'Programming and Computer Science', 2], ['math-studio', 'مريم عادل', 'Mariam Adel', 'الرياضيات', 'Mathematics', 4], ['english-studio', 'عمر سامي', 'Omar Sami', 'الإنجليزية', 'English', 6], ['chemistry-studio', 'سارة أمين', 'Sara Amin', 'الكيمياء', 'Chemistry', 8], ['sheko', 'كريم حسن', 'Karim Hassan', 'الدراسات الاجتماعية', 'Social Studies', 10]];
            $names = [['يوسف علي', 'Youssef Ali'], ['ملك أحمد', 'Malak Ahmed'], ['آدم خالد', 'Adam Khaled'], ['نور محمود', 'Nour Mahmoud'], ['ليلى سمير', 'Laila Samir'], ['زياد عمر', 'Ziad Omar'], ['هنا عادل', 'Hana Adel'], ['عمر كريم', 'Omar Karim'], ['ريم حسن', 'Reem Hassan'], ['آية مصطفى', 'Aya Mostafa']];
            $teachers[] = ['quran-studio', 'عبد الرحمن محمود', 'Abdulrahman Mahmoud', 'القرآن والتجويد لغير الناطقين بالعربية', 'Quran and Tajweed for Non-Arabic Speakers', 6];
            foreach ($teachers as $index => [$slug,$ar,$en,$subjectAr,$subjectEn,$count]) {
                if ($onlyWorkspace !== null && $slug !== $onlyWorkspace) {
                    continue;
                }
                $n = $index + 1;
                $tenant = Tenant::factory()->create(['slug' => $slug, 'name_ar' => $ar.' — مساحة تجريبية', 'name_en' => $en.' — Fictional Studio', 'published_at' => now()->subMinute(), 'headline_ar' => 'افهم '.$subjectAr.' بخطوات واضحة.', 'headline_en' => 'Discover '.$subjectEn.' with clarity.', 'introduction_ar' => 'صفحة معلّم وهمي لتجربة الشرح والمتابعة والتقييم.', 'introduction_en' => 'A fictional teacher profile for exploring lessons, feedback and assessments.', 'bio_ar' => 'هوية تجريبية وليست معلّمًا حقيقيًا. نستخدم الأمثلة والتطبيقات لتنظيم تجربة تعلّم واضحة.', 'bio_en' => 'A fictional identity, not a real educator. Exploring clear examples, practice and thoughtful learning.', 'experience_ar' => 'محتوى تجريبي لعرض أسلوب التدريس', 'experience_en' => 'Fictional teaching approach showcase', 'specializations' => [['ar' => $subjectAr, 'en' => $subjectEn]], 'public_grade_levels' => [['ar' => 'الثالث الثانوي', 'en' => 'Grade 12']], 'brand_color' => $index % 2 ? 'emerald' : 'indigo']);
                $owner = User::factory()->forTenant($tenant)->owner()->create(['name_ar' => $ar, 'name_en' => $en, 'username' => 'teacher'.$n, 'mobile' => '+999000000100'.$n, 'email' => 'teacher'.$n.'@example.test', 'password' => $password, 'must_change_password' => false]);
                $year = SchoolYear::factory()->forTenant($tenant)->create(['name_ar' => 'العام التجريبي ٢٠٢٦–٢٠٢٧', 'name_en' => 'Fictional 2026–2027']);
                $term = Term::factory()->forTenant($tenant)->create(['school_year_id' => $year->id, 'name_ar' => 'الفصل الأول', 'name_en' => 'First term']);
                $level = GradeLevel::factory()->forTenant($tenant)->create(['name_ar' => 'الثالث الثانوي', 'name_en' => 'Grade 12', 'code' => 'grade12']);
                $subject = Subject::factory()->forTenant($tenant)->create(['name_ar' => $subjectAr, 'name_en' => $subjectEn, 'code' => 'subject'.$n]);
                $group = Group::factory()->forTenant($tenant)->create(['teacher_id' => $owner->id, 'school_year_id' => $year->id, 'term_id' => $term->id, 'grade_level_id' => $level->id, 'subject_id' => $subject->id, 'name_ar' => 'مجموعة التميّز التجريبية', 'name_en' => 'Fictional discovery group', 'capacity' => 20, 'location' => 'قاعة تجريبية ١']);
                $past = ClassSession::factory()->forTenant($tenant)->create(['group_id' => $group->id, 'starts_at' => now()->subDays(2)->setTime(14, 0), 'ends_at' => now()->subDays(2)->setTime(15, 0), 'status' => 'completed', 'title_ar' => 'تطبيقات ومراجعة تجريبية', 'title_en' => 'Fictional practice lesson']);
                ClassSession::factory()->forTenant($tenant)->create(['group_id' => $group->id, 'starts_at' => now()->addDays(2)->setTime(14, 0), 'ends_at' => now()->addDays(2)->setTime(15, 0), 'title_ar' => 'الحصة القادمة: فهم وتطبيق', 'title_en' => 'Next lesson: understanding and practice']);
                $paper = Assessment::factory()->forTenant($tenant)->manual()->create(['group_id' => $group->id, 'status' => 'scheduled', 'published_at' => now()->subDays(3), 'results_published_at' => now()->subDay(), 'title_ar' => 'تقييم تدريبي منشور', 'title_en' => 'Released fictional checkpoint', 'maximum_mark' => '20.00', 'assessed_on' => now()->subDays(2)->toDateString()]);
                $task = Task::factory()->forTenant($tenant)->create(['title_ar' => 'تطبيق عملي قصير', 'title_en' => 'A short practice task', 'instructions_ar' => 'اقرأ ملخّص الدرس واكتب ثلاث أفكار تعلّمتها.', 'instructions_en' => 'Read the lesson summary and write three things you learned.', 'status' => 'published', 'published_at' => now()->subDay(), 'due_at' => now()->addDays(5)]);
                $this->portfolio($owner, $tenant, 'teacher-'.$n, $ar, $en, $subjectAr.' بطريقة أبسط', $subjectEn.' made clear', true);
                for ($j = 1; $j <= $count; $j++) {
                    [$nameAr,$nameEn] = $names[$j - 1];
                    $user = User::factory()->forTenant($tenant)->create(['name_ar' => $nameAr, 'name_en' => $nameEn, 'username' => 'student'.$j, 'mobile' => '+999'.str_pad((string) ($n * 100 + $j), 10, '0', STR_PAD_LEFT), 'email' => 'student'.$n.'-'.$j.'@example.test', 'password' => $password, 'must_change_password' => false]);
                    $student = StudentProfile::factory()->forTenant($tenant)->create(['user_id' => $user->id, 'slug' => 'student-'.$j, 'reference' => 'T'.$n.'-ST'.str_pad((string) $j, 3, '0', STR_PAD_LEFT), 'grade_level_id' => $level->id, 'biography' => 'طالب وهمي يحب التعلّم والتصميم والعمل الجماعي.', 'guardian_name' => 'ولي أمر تجريبي', 'guardian_mobile' => '+999000009'.str_pad((string) ($n * 100 + $j), 4, '0', STR_PAD_LEFT)]);
                    app(ManageEnrollments::class)->replace($student, [$group->id]);
                    SessionRosterEntry::factory()->forTenant($tenant)->create(['class_session_id' => $past->id, 'student_profile_id' => $student->id]);
                    AttendanceRecord::factory()->forTenant($tenant)->create(['class_session_id' => $past->id, 'student_profile_id' => $student->id, 'marked_by_user_id' => $owner->id, 'status' => $j % 4 === 0 ? 'late' : 'present']);
                    AssessmentRecipient::factory()->forTenant($tenant)->create(['assessment_id' => $paper->id, 'student_profile_id' => $student->id]);
                    AssessmentResult::factory()->forTenant($tenant)->create(['assessment_id' => $paper->id, 'assessment_mode' => 'manual', 'assessment_attempt_id' => null, 'student_profile_id' => $student->id, 'mark' => (string) (14 + $j % 7).'.00', 'graded_by_user_id' => $owner->id, 'published_at' => now()->subDay()]);
                    TaskAssignment::factory()->forTenant($tenant)->create(['task_id' => $task->id, 'student_profile_id' => $student->id]);
                    $this->portfolio($user, $tenant, 'student-'.$n.'-'.$j, $nameAr, $nameEn, 'أتعلّم وأصنع أفكارًا جديدة', 'Learning and creating new ideas', false);
                }
            }
        });
    }

    private function portfolio(User $user, Tenant $tenant, string $handle, string $ar, string $en, string $headlineAr, string $headlineEn, bool $publish): void
    {
        $row = (new Portfolio)->forceFill(['tenant_id' => $tenant->id, 'user_id' => $user->id, 'handle' => $handle, 'name_ar' => $ar, 'name_en' => $en, 'headline_ar' => $headlineAr, 'headline_en' => $headlineEn, 'bio_ar' => 'بورتفوليو وهمي للتجربة. أحب تبسيط الأفكار، والتعلّم المستمر، وتحويل المعرفة إلى تطبيقات واضحة.', 'bio_en' => 'A fictional portfolio for testing. I enjoy clear ideas, continuous learning and turning knowledge into useful practice.', 'skills' => [['ar' => 'التواصل', 'en' => 'Communication'], ['ar' => 'حل المشكلات', 'en' => 'Problem solving'], ['ar' => 'التفكير الإبداعي', 'en' => 'Creative thinking']], 'services' => [['title' => ['ar' => 'عرض الأفكار بوضوح', 'en' => 'Communicating ideas'], 'description' => ['ar' => 'محتوى وهمي يوضّح طريقة تقديم الأفكار وتنظيمها.', 'en' => 'Fictional content demonstrating clear and organized ideas.']]], 'brand_mode' => 'text', 'brand_label' => collect(explode(' ', $en))->map(fn ($v) => substr($v, 0, 1))->take(2)->implode(''), 'published' => $publish, 'revision' => 1]);
        $row->save();
        DB::table('portfolio_handles')->insert(['tenant_id' => $tenant->id, 'portfolio_id' => $row->id, 'handle' => $handle, 'created_at' => now(), 'updated_at' => now()]);
    }
}
