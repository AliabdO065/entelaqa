<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformActivityLog extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $hidden = ['metadata'];

    protected function casts(): array
    {
        return ['occurred_at' => 'immutable_datetime', 'metadata' => 'array'];
    }

    public function actorAdmin(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'actor_admin_id');
    }
}
