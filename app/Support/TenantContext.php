<?php

namespace App\Support;

use App\Models\Tenant;

final class TenantContext
{
    private ?Tenant $tenant = null;

    public function set(Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function get(): Tenant
    {
        abort_unless($this->tenant, 404);

        return $this->tenant;
    }
}
