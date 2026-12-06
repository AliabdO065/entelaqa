<?php

require __DIR__.'/prepare-academic-browser.php';
use App\Actions\SavePortfolio;
use App\Models\Tenant;
use App\Support\TenantContext;

$tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
app(TenantContext::class)->set($tenant);
if ($tenant->published_at === null) {
    $tenant->forceFill(['published_at' => now()->subMinute()])->save();
}
$base = ['name_ar' => 'نور — حكاية بتتطور', 'name_en' => 'Nour Creative', 'headline_ar' => 'تصميم وأفكار بتعمل فرق.', 'headline_en' => 'Thoughtful design. A curious mind.', 'bio_ar' => 'مساحة تجريبية وهمية لعرض التصميم. بحب أحوّل الأفكار لتجارب بسيطة وواضحة، وأتعلّم حاجة جديدة في كل مشروع.', 'bio_en' => 'A fictional portfolio for visual testing. I turn ideas into thoughtful, clear experiences and learn something new with every project.',
    'skills' => [['ar' => 'تصميم واجهات', 'en' => 'Interface design'], ['ar' => 'التفكير الإبداعي', 'en' => 'Creative thinking'], ['ar' => 'حل المشكلات', 'en' => 'Problem solving'], ['ar' => 'التواصل', 'en' => 'Communication']],
    'services' => [['title' => ['ar' => 'تجارب رقمية واضحة', 'en' => 'Clear digital experiences'], 'description' => ['ar' => 'أفكار وواجهات تجمع بين البساطة والتفاصيل المدروسة.', 'en' => 'Ideas and interfaces with a balance of clarity and carefully considered details.']], ['title' => ['ar' => 'أفكار مرئية', 'en' => 'Visual storytelling'], 'description' => ['ar' => 'ترجمة الأفكار إلى تصميم يساعد على فهم الرسالة.', 'en' => 'Turning ideas into designs that help people understand a message.']]], 'brand_mode' => 'text', 'brand_label' => 'NC', 'published' => true, 'expected_revision' => 0];
$owner = $tenant->owner;
app(SavePortfolio::class)->run($owner, $tenant, [...$base, 'handle' => 'fictional-mentor', 'name_ar' => 'مساحة تعليمية تجريبية', 'name_en' => 'Fictional Mentor', 'headline_ar' => 'معرفة أوضح. وتجربة تعلّم أقرب.', 'headline_en' => 'Clearer knowledge. More meaningful learning.']);
$student = $tenant->studentProfiles()->whereSlug('learner-1')->firstOrFail();
$student->user->forceFill(['password' => getenv('AUTH_STUDENT_PASSWORD'), 'must_change_password' => false])->save();
app(SavePortfolio::class)->run($student->user, $tenant, [...$base, 'handle' => 'fictional-nour']);
echo "Prepared fictional teacher/student portfolios only in the owned disposable database.\n";
