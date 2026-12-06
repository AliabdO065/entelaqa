<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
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

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }
}
