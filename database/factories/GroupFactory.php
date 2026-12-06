<?php

namespace Database\Factories;

use App\Models\GradeLevel;
use App\Models\Group;
use App\Models\SchoolYear;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;

class GroupFactory extends TenantOwnedFactory
{
    protected $model = Group::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'teacher_id' => fn (array $a) => (User::forTenant($a['tenant_id'])->where('role', 'owner')->first() ?? User::factory()->forTenant($a['tenant_id'])->owner()->create())->id,
            'school_year_id' => fn (array $a) => (SchoolYear::forTenant($a['tenant_id'])->first() ?? SchoolYear::factory()->forTenant($a['tenant_id'])->create())->id,
            'grade_level_id' => fn (array $a) => GradeLevel::factory()->forTenant($a['tenant_id'])->create()->id,
            'subject_id' => fn (array $a) => Subject::factory()->forTenant($a['tenant_id'])->create()->id,
            'name_ar' => 'Sample group',
            'name_en' => 'Sample Group',
            'status' => 'active',
            'location' => 'Sample Room 01',
        ];
    }
}
