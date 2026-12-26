<?php

namespace App\Support;

use App\Models\Tenant;
use App\Models\User;

/**
 * Starting content for a portfolio that has never been saved (owner request, 2026-12-26): the editor opens full
 * instead of empty. Built only from the account's real names, the workspace name and its public subjects, plus
 * neutral wording the person edits. Nothing is saved or published on GET; publication stays the account
 * holder's explicit choice, and no qualification, result or testimonial is invented.
 */
final class PortfolioDraft
{
    public static function defaults(Tenant $tenant, User $user, bool $teacher): array
    {
        $workspace = ['ar' => $tenant->name_ar, 'en' => $tenant->name_en ?: $tenant->name_ar];
        $name = $user->role->value === 'owner' ? $workspace : ['ar' => $user->name_ar, 'en' => $user->name_en ?: $user->name_ar];
        if ($teacher) {
            $subjects = collect($tenant->specializations ?? [])->filter(fn ($s) => is_array($s) && ! empty($s['ar']))->take(8)
                ->map(fn ($s) => ['ar' => mb_substr($s['ar'], 0, 80), 'en' => mb_substr($s['en'] ?? '', 0, 80)])->values()->all();
            $list = ['ar' => implode('، ', array_column($subjects, 'ar')), 'en' => implode(', ', array_filter(array_column($subjects, 'en')))];

            return [
                'headline_ar' => $tenant->headline_ar ?: ($list['ar'] ? 'تعليم '.$list['ar'].' بخطة واضحة ومتابعة مستمرة' : 'تعليم بخطة واضحة ومتابعة مستمرة لكل طالب'),
                'headline_en' => $tenant->headline_en ?: ($list['en'] ? 'Teaching '.$list['en'].' with a clear plan and steady follow-up' : 'Teaching with a clear plan and steady follow-up for every student'),
                'bio_ar' => $tenant->bio_ar ?: ($tenant->introduction_ar ?: 'مرحبًا بكم في '.$workspace['ar'].'. نساعد الطلاب على الفهم خطوة بخطوة، وننظم الحصص والواجبات والاختبارات في مكان واحد حتى يتابع كل طالب تقدمه بوضوح. عدّل هذه الفقرة لتعرّف الزوار بخبرتك وطريقتك في التدريس.'),
                'bio_en' => $tenant->bio_en ?: ($tenant->introduction_en ?: 'Welcome to '.$workspace['en'].'. We help students understand step by step and keep lessons, homework and exams in one place so everyone can follow their progress clearly. Edit this paragraph to introduce your experience and teaching approach.'),
                'skills' => $subjects ?: [['ar' => 'شرح مبسط', 'en' => 'Clear explanations'], ['ar' => 'متابعة فردية', 'en' => 'Individual follow-up'], ['ar' => 'تنظيم الوقت', 'en' => 'Time management']],
                'services' => [
                    ['title' => ['ar' => 'حصص جماعية', 'en' => 'Group lessons'], 'description' => ['ar' => 'مجموعات بمواعيد ثابتة وشرح منظم لكل درس.', 'en' => 'Groups on a fixed schedule with an organized explanation of every lesson.']],
                    ['title' => ['ar' => 'متابعة فردية', 'en' => 'Individual follow-up'], 'description' => ['ar' => 'متابعة لمستوى كل طالب وحضوره وواجباته.', 'en' => 'Following each student’s level, attendance and homework.']],
                    ['title' => ['ar' => 'اختبارات دورية', 'en' => 'Regular quizzes'], 'description' => ['ar' => 'اختبارات قصيرة لقياس الفهم ومراجعة النقاط الصعبة.', 'en' => 'Short quizzes to check understanding and review difficult points.']],
                ],
                'interests' => [],
                'name_ar' => $name['ar'], 'name_en' => $name['en'],
            ];
        }

        return [
            'headline_ar' => 'طالب في '.$workspace['ar'].' أتعلّم وأتطور كل يوم',
            'headline_en' => 'Student at '.$workspace['en'].', learning and growing every day',
            'bio_ar' => 'أنا '.$name['ar'].'، أدرس في '.$workspace['ar'].'. أحب أن أتعلم بخطوات ثابتة وأنظّم وقتي بين المذاكرة والهوايات. سأضيف هنا أهدافي ومشروعاتي وما أفخر به.',
            'bio_en' => 'I am '.$name['en'].', studying at '.$workspace['en'].'. I like learning in steady steps and balancing study time with my hobbies. I will add my goals, projects and proud moments here.',
            'skills' => [['ar' => 'التعلّم الذاتي', 'en' => 'Self-learning'], ['ar' => 'تنظيم الوقت', 'en' => 'Time management'], ['ar' => 'العمل الجماعي', 'en' => 'Teamwork']],
            'services' => [],
            'interests' => [
                ['category' => 'hobby', 'name' => ['ar' => 'القراءة', 'en' => 'Reading']],
                ['category' => 'sport', 'name' => ['ar' => 'كرة القدم', 'en' => 'Football']],
                ['category' => 'talent', 'name' => ['ar' => 'حل المشكلات', 'en' => 'Problem solving']],
            ],
            'name_ar' => $name['ar'], 'name_en' => $name['en'],
        ];
    }
}
