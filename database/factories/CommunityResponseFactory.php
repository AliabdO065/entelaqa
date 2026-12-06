<?php

namespace Database\Factories;

use App\Models\CommunityPost;
use App\Models\CommunityResponse;
use App\Models\StudentProfile;
use App\Models\Tenant;

class CommunityResponseFactory extends TenantOwnedFactory
{
    protected $model = CommunityResponse::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'community_post_id' => fn (array $a) => CommunityPost::factory()->forTenant($a['tenant_id'])->create(['kind' => 'activity', 'starts_at' => now()->addDay(), 'status' => 'published', 'published_at' => now()])->id,
            'student_profile_id' => fn (array $a) => StudentProfile::factory()->forTenant($a['tenant_id'])->create()->id, 'status' => 'interested'];
    }
}
