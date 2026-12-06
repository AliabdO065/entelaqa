<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class GradeLevel extends TenantModel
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
        return $this->hasMany(Group::class, 'grade_level_id');
    }
}
