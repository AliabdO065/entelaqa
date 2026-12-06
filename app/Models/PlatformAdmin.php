<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Models\Concerns\HasCanonicalMobile;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;

class PlatformAdmin extends Authenticatable
{
    use HasCanonicalMobile;
    use HasFactory;
    use SoftDeletes;

    protected $fillable = ['name_ar', 'name_en', 'mobile', 'locale', 'appearance'];

    protected $hidden = ['password', 'remember_token', 'auth_version'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'status' => AccountStatus::class,
            'must_change_password' => 'boolean',
            'auth_version' => 'integer',
            'password_changed_at' => 'immutable_datetime',
            'last_login_at' => 'immutable_datetime',
        ];
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class, 'actor_admin_id');
    }

    public function platformActivityLogs(): HasMany
    {
        return $this->hasMany(PlatformActivityLog::class, 'actor_admin_id');
    }
}
