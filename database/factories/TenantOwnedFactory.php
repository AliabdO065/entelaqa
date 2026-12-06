<?php

namespace Database\Factories;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

abstract class TenantOwnedFactory extends Factory
{
    /** Supply this explicitly when assembling related records in one workspace. */
    public function forTenant(Tenant|int $tenant): static
    {
        return $this->state(['tenant_id' => $tenant instanceof Tenant ? $tenant->getKey() : $tenant]);
    }
}
