<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class LearningResource extends TenantModel
{
    use SoftDeletes;

    protected $hidden = ['path'];

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id')->withTrashed();
    }

    public function administrator(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'uploaded_by_admin_id')->withTrashed();
    }

    public function audienceGroup(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'audience_group_id');
    }

    /** Students a file was shared with individually. */
    public function recipients(): BelongsToMany
    {
        return $this->belongsToMany(StudentProfile::class, 'learning_resource_students')->withTimestamps();
    }

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }
}
