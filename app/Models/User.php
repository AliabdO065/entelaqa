<?php

namespace App\Models;

use App\Enums\AccountRole;
use App\Enums\AccountStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasCanonicalMobile;
use App\Support\AccountUsername;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    use BelongsToTenant;
    use HasCanonicalMobile;
    use HasFactory;
    use SoftDeletes;

    protected $fillable = ['name_ar', 'name_en', 'mobile', 'locale', 'appearance'];

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            if (blank($user->username)) {
                $user->username = AccountUsername::generate($user->role?->value ?? 'student');
            }
        });
        static::saving(function (User $user): void {
            if (is_string($user->username)) {
                $user->username = AccountUsername::normalize($user->username);
            }
        });
    }

    protected $hidden = ['password', 'remember_token', 'owner_tenant_key', 'auth_version'];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'password' => 'hashed',
            'role' => AccountRole::class,
            'status' => AccountStatus::class,
            'must_change_password' => 'boolean',
            'auth_version' => 'integer',
            'password_changed_at' => 'immutable_datetime',
            'last_login_at' => 'immutable_datetime',
        ];
    }

    public function studentProfile(): HasOne
    {
        return $this->hasOne(StudentProfile::class, 'user_id');
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class, 'actor_user_id');
    }

    public function assignedStudents(): HasMany
    {
        return $this->hasMany(StudentProfile::class, 'assigned_teacher_user_id');
    }
}
