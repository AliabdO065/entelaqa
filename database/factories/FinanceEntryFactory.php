<?php

namespace Database\Factories;

use App\Models\FinanceEntry;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Str;

class FinanceEntryFactory extends TenantOwnedFactory
{
    protected $model = FinanceEntry::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'student_profile_id' => null, 'kind' => 'expense', 'amount' => '100.00', 'paid_on' => now()->toDateString(), 'category' => 'materials', 'description' => 'Fictional materials',
            'request_key' => (string) Str::uuid(), 'request_hash' => hash('sha256', 'fictional factory only'), 'created_by_user_id' => fn (array $a) => (User::forTenant($a['tenant_id'])->where('role', 'owner')->first() ?? User::factory()->forTenant($a['tenant_id'])->owner()->create())->id];
    }

    public function receipt(?int $student = null): static
    {
        return $this->state(fn (array $a) => ['kind' => 'receipt', 'student_profile_id' => $student ?? StudentProfile::factory()->forTenant($a['tenant_id'])->create()->id, 'category' => 'student_fee']);
    }
}
