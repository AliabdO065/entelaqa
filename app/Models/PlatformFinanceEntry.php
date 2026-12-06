<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformFinanceEntry extends Model
{
    use HasFactory;

    public function administrator(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'created_by_admin_id')->withTrashed();
    }

    protected $guarded = ['id'];

    protected $hidden = ['request_hash', 'request_key'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_on' => 'immutable_date', 'voided_at' => 'immutable_datetime', 'description' => 'encrypted', 'void_reason' => 'encrypted'];
    }
}
