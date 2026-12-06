<?php

namespace Database\Factories;

use App\Models\StudentCard;
use App\Models\StudentProfile;
use App\Models\Tenant;

class StudentCardFactory extends TenantOwnedFactory
{
    protected $model = StudentCard::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'student_profile_id' => function (array $a) {
            $student = StudentProfile::factory()->forTenant($a['tenant_id'])->create();
            $student->cards()->whereNull('revoked_at')->update(['revoked_at' => now()]);

            return $student->id;
        }, 'identifier' => bin2hex(random_bytes(16))];
    }
}
