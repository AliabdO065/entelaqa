<?php

namespace Database\Factories;

use App\Models\Tenant;
use App\Models\User;

class UserFactory extends TenantOwnedFactory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'name_ar' => 'Sample learner',
            'name_en' => 'Sample Learner '.fake()->numerify('#####'),
            'mobile' => '+999'.fake()->unique()->numerify('##########'),
            'username' => 'learner-'.bin2hex(random_bytes(8)),
            'password' => bin2hex(random_bytes(32)),
            'role' => 'student',
            'status' => 'active',
            'locale' => 'ar',
            'appearance' => 'light',
            'must_change_password' => true,
            'auth_version' => 1,
        ];
    }

    public function owner(): static
    {
        return $this->state(['role' => 'owner', 'name_en' => 'Sample Teacher']);
    }

    public function student(): static
    {
        return $this->state(['role' => 'student']);
    }

    public function instructor(): static
    {
        return $this->state(['role' => 'instructor', 'name_en' => 'Sample Assistant Teacher']);
    }
}
