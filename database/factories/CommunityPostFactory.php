<?php

namespace Database\Factories;

use App\Models\CommunityPost;
use App\Models\Tenant;
use App\Models\User;

class CommunityPostFactory extends TenantOwnedFactory
{
    protected $model = CommunityPost::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'created_by_user_id' => fn (array $a) => User::where('tenant_id', $a['tenant_id'])->where('role', 'owner')->value('id') ?? User::factory()->forTenant($a['tenant_id'])->owner()->create()->id,
            'kind' => 'announcement', 'status' => 'draft', 'title_ar' => 'إعلان تجريبي', 'title_en' => 'Fictional announcement',
            'body_ar' => 'تفاصيل تجريبية للطلاب.', 'body_en' => 'Fictional details for students.'];
    }
}
