<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Support\InstructorAccess;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

abstract class TenantModel extends Model
{
    use BelongsToTenant, HasFactory;

    protected $guarded = ['id', 'tenant_id'];

    protected static function boot(): void
    {
        parent::boot();
        static::addGlobalScope('instructor', fn ($query) => InstructorAccess::scope($query));
        static::saving(fn ($record) => InstructorAccess::prepare($record));
    }
}
