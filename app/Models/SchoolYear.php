<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SchoolYear extends TenantModel
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
        ];
    }

    public function terms(): HasMany
    {
        return $this->hasMany(Term::class, 'school_year_id');
    }

    public function groups(): HasMany
    {
        return $this->hasMany(Group::class, 'school_year_id');
    }
}
