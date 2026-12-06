<?php

namespace App\Models\Concerns;

use App\Models\Tenant;
use App\Models\TenantModel;
use App\Support\InstructorAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

trait BelongsToTenant
{
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** Explicit scoping; authorization and collection filtering remain the caller's responsibility. */
    public function scopeForTenant(Builder $query, Tenant|int $tenant): Builder
    {
        $id = $tenant instanceof Tenant ? $tenant->getKey() : $tenant;
        if (! is_int($id) || $id < 1) {
            throw new InvalidArgumentException('A persisted tenant is required.');
        }

        if ($this instanceof TenantModel) {
            $query->withoutGlobalScope('instructor');
            InstructorAccess::scope($query);
        }

        return $query->where($this->qualifyColumn('tenant_id'), $id);
    }
}
