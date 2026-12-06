<?php

// Public presentation content only. Replace with a published, allowlisted tenant DTO later.
// No invented personal identity, qualifications, outcomes or testimonials.
return [
    'featured_teacher' => 'physics-studio',
    'teachers' => [
        'physics-studio' => [
            'slug' => 'physics-studio',
            'active' => true,
            'published' => true,
            'isTemplate' => true,
            'displayName' => ['ar' => 'مساحة الفيزياء', 'en' => 'The Physics Studio'],
            'headline' => ['ar' => 'افهم الفكرة. ثم اصنع تقدّمك.', 'en' => 'Understand the idea. Find your momentum.'],
            'introduction' => [
                'ar' => 'مساحة مدروسة لتعلّم الفيزياء: شرح واضح، وتطبيق متدرّج، ومتابعة تجعل الخطوة التالية أقرب.',
                'en' => 'A considered space to learn physics: clear explanations, guided practice, and feedback that makes the next step feel within reach.',
            ],
            'biography' => [
                'ar' => 'التعلّم يبدأ بسؤال جيد. تقدّم هذه الصفحة نموذجًا لمساحة يعرّف فيها المعلّم بأسلوبه، ويشارك مسارات التعلّم، ويستقبل استفسارات الطلاب وأولياء الأمور.',
                'en' => 'Learning starts with a good question. This template gives an educator a place to introduce their approach, share learning pathways, and welcome questions from students and families.',
            ],
            'experience' => null,
            'subjects' => [['ar' => 'الفيزياء', 'en' => 'Physics']],
            'levels' => [
                ['ar' => 'الثاني الثانوي', 'en' => 'Grade 11'],
                ['ar' => 'الثالث الثانوي', 'en' => 'Grade 12'],
            ],
            'courses' => [
                [
                    'id' => 'mechanics', 'kind' => 'course',
                    'title' => ['ar' => 'الميكانيكا، خطوة بخطوة', 'en' => 'Mechanics, step by step'],
                    'description' => ['ar' => 'ابنِ فهمك للحركة والقوى، ثم اختبر أفكارك بمسائل متدرّجة.', 'en' => 'Build your understanding of motion and forces, then put ideas to work with progressive problems.'],
                    'level' => ['ar' => 'الثاني الثانوي', 'en' => 'Grade 11'],
                    'focus' => ['ar' => 'شرح وتطبيق', 'en' => 'Concepts & practice'],
                ],
                [
                    'id' => 'electricity', 'kind' => 'course',
                    'title' => ['ar' => 'من الشحنة إلى المجال', 'en' => 'From charge to field'],
                    'description' => ['ar' => 'اربط بين الشحنات والمجالات والجهد الكهربائي بصورة أوضح.', 'en' => 'Connect charges, fields, and electric potential with a clearer picture of how they work.'],
                    'level' => ['ar' => 'الثالث الثانوي', 'en' => 'Grade 12'],
                    'focus' => ['ar' => 'فهم مترابط', 'en' => 'Connected understanding'],
                ],
                [
                    'id' => 'revision', 'kind' => 'review',
                    'title' => ['ar' => 'مراجعة بثقة وهدوء', 'en' => 'A calmer approach to revision'],
                    'description' => ['ar' => 'رتّب الأفكار الأساسية، وتمرّن على الأسئلة، وحدّد ما يحتاج إلى مراجعة.', 'en' => 'Revisit key ideas, practise questions, and identify what deserves another look.'],
                    'level' => ['ar' => 'الثالث الثانوي', 'en' => 'Grade 12'],
                    'focus' => ['ar' => 'مراجعة منظّمة', 'en' => 'Focused revision'],
                ],
            ],
        ],
    ],
];
