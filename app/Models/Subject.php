<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Subject extends TenantModel
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    public function groups(): HasMany
    {
        return $this->hasMany(Group::class, 'subject_id');
    }
}
