<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceChange extends TenantModel
{
    protected function casts(): array
    {
        return ['occurred_at' => 'immutable_datetime', 'revision' => 'integer'];
    }

    public function attendanceRecord(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class);
    }

    public function actorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id')->withTrashed();
    }

    public function actorAdmin(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'actor_admin_id')->withTrashed();
    }
}
