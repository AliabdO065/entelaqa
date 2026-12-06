<?php

namespace Database\Factories;

use App\Models\StudentProfile;
use App\Models\StudentSlug;
use App\Models\Tenant;

class StudentSlugFactory extends TenantOwnedFactory
{
    protected $model = StudentSlug::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'student_profile_id' => fn (array $a) => StudentProfile::factory()->forTenant($a['tenant_id'])->create()->id,
            'slug' => 'previous-'.fake()->unique()->numerify('##########')];
    }
}
