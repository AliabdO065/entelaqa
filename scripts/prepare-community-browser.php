<?php

require __DIR__.'/prepare-academic-browser.php';

use App\Actions\ManageCommunity;
use App\Models\CommunityPost;
use App\Models\Tenant;
use App\Support\TenantContext;

$tenant = Tenant::whereSlug('sample-alpha')->firstOrFail();
app(TenantContext::class)->set($tenant);
if (CommunityPost::forTenant($tenant)->where('title_en', 'Community capacity fixture')->exists()) {
    throw new RuntimeException('Community browser fixture already exists; refusing replacement.');
}
$password = getenv('AUTH_STUDENT_PASSWORD');
if (! is_string($password) || strlen($password) < 16 || strlen($password) > 72) {
    throw new RuntimeException('Private disposable student password required.');
}
$tenant->studentProfiles()->whereSlug('learner-2')->firstOrFail()->user->forceFill(['password' => $password, 'must_change_password' => false])->save();
$tenant->forceFill(['public_contact_phone' => '+201012345678', 'public_contact_email' => 'teacher-browser@example.test'])->save();
$base = ['kind' => 'activity', 'status' => 'published', 'title_ar' => 'مباراة كورة تجريبية', 'title_en' => 'Community capacity fixture', 'body_ar' => 'دعوة تجريبية لمباراة ودّية. اختر ردك قبل الموعد.',
    'body_en' => 'A fictional friendly match. Choose your response before the activity.', 'location_ar' => 'الملعب التجريبي', 'location_en' => 'Fictional pitch',
    'starts_at' => now()->addDays(2)->toIso8601ZuluString(), 'capacity' => 1, 'expected_revision' => 0];
app(ManageCommunity::class)->run($tenant->owner, $tenant, 'store', $base);
app(ManageCommunity::class)->run($tenant->owner, $tenant, 'store', [...$base, 'kind' => 'announcement', 'starts_at' => null, 'capacity' => null, 'title_ar' => 'إعلان تجريبي للمراجعة', 'title_en' => 'Fictional study announcement']);
app(ManageCommunity::class)->run($tenant->owner, $tenant, 'store', [...$base, 'status' => 'draft', 'title_ar' => 'مسودة خاصة', 'title_en' => 'Private community draft']);
echo "Prepared fictional community activities and contact fields in the disposable database.\n";
