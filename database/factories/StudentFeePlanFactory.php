<?php

namespace Database\Factories;

use App\Models\StudentFeePlan;
use App\Models\StudentProfile;
use App\Models\Tenant;
use Illuminate\Support\Str;

class StudentFeePlanFactory extends TenantOwnedFactory
{
    protected $model = StudentFeePlan::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'student_profile_id' => fn (array $a) => StudentProfile::factory()->forTenant($a['tenant_id'])->create()->id, 'kind' => 'monthly', 'amount' => '300.00', 'starts_on' => now()->toDateString(), 'label' => 'Fictional fee arrangement', 'request_key' => (string) Str::uuid(), 'request_hash' => hash('sha256', 'fictional factory only')];
    }
}
