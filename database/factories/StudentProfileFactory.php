<?php

namespace Database\Factories;

use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;

class StudentProfileFactory extends TenantOwnedFactory
{
    protected $model = StudentProfile::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'user_id' => fn (array $a) => User::factory()->forTenant($a['tenant_id'])->create()->id,
            'slug' => 'student-'.fake()->unique()->numerify('##########'),
            'reference' => 'ST-'.fake()->unique()->numerify('########'),
        ];
    }
}
