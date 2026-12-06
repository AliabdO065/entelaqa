<?php

require __DIR__.'/prepare-community-browser.php';

use App\Actions\ManageCommunity;

$base = ['status' => 'published', 'title_ar' => 'استطلاع تجريبي', 'title_en' => 'Fictional quick poll', 'body_ar' => 'اختر موضوع المراجعة القادم.', 'body_en' => 'Choose the next revision topic.',
    'closes_at' => now()->addDays(3)->toIso8601ZuluString(), 'expected_revision' => 0];
app(ManageCommunity::class)->run($tenant->owner, $tenant, 'store', [...$base, 'kind' => 'poll', 'poll_options' => [['label_ar' => 'القوى', 'label_en' => 'Forces'], ['label_ar' => 'الطاقة', 'label_en' => 'Energy']]]);
app(ManageCommunity::class)->run($tenant->owner, $tenant, 'store', [...$base, 'kind' => 'challenge', 'title_ar' => 'تحدّي الأسبوع التجريبي', 'title_en' => 'Fictional weekly challenge', 'body_ar' => 'اشرح مثالًا على حفظ الطاقة من الحياة اليومية.', 'body_en' => 'Explain an everyday example of energy conservation.']);
echo "Prepared fictional poll and challenge in the owned disposable database.\n";
