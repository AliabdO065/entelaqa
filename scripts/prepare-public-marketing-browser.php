<?php

use App\Models\Tenant;

// This script inherits the strict disposable MySQL guard. Never use application identities.
require __DIR__.'/prepare-management-browser.php';

Tenant::whereSlug('sample-alpha')->firstOrFail()->forceFill(['published_at' => now()->subDay(), 'headline_ar' => 'مساحة تعليمية للاختبار', 'headline_en' => 'Fictional learning workspace', 'bio_ar' => 'محتوى تعريفي تجريبي لاختبار الصفحات العامة.', 'bio_en' => 'Fictional public content for browser verification.'])->save();
echo "Prepared fictional published marketing content.\n";
