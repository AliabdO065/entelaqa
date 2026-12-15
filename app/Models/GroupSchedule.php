<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class GroupSchedule extends TenantModel
{
    use SoftDeletes;

    protected $hidden = ['meeting_url'];

    protected function casts(): array
    {
        return ['meeting_url' => 'encrypted', 'weekday' => 'integer', 'effective_from' => 'immutable_date', 'effective_until' => 'immutable_date'];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class)->withTrashed();
    }

    public function classSessions(): HasMany
    {
        return $this->hasMany(ClassSession::class);
    }
}
