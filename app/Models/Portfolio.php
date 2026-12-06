<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Portfolio extends TenantModel
{
    protected function casts(): array
    {
        return ['published' => 'boolean', 'revision' => 'integer', 'skills' => 'array', 'services' => 'array', 'team' => 'array', 'interests' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
