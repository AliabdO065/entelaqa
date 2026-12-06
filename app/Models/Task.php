<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Task extends TenantModel
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'due_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'edit_revision' => 'integer',
        ];
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TaskAssignment::class, 'task_id');
    }

    public function targetGroups(): HasMany
    {
        return $this->hasMany(TaskGroup::class, 'task_id');
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'task_groups', 'task_id', 'group_id')->withPivot('tenant_id')->withTimestamps();
    }
}
