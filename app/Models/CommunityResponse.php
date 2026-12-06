<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommunityResponse extends TenantModel
{
    protected function casts(): array
    {
        return ['revision' => 'integer'];
    }

    public function studentProfile(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class)->withTrashed();
    }

    public function scopeReserved(Builder $query): Builder
    {
        // Account archival/restoration must not silently free and then overbook a confirmed place.
        return $query->where('status', 'going');
    }
}
