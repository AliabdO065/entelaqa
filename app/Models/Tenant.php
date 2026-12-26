<?php

namespace App\Models;

use App\Enums\AccountRole;
use App\Enums\AccountStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tenant extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'status' => AccountStatus::class,
            'team_enabled' => 'boolean',
            'community_enabled' => 'boolean',
            'published_at' => 'immutable_datetime',
            'specializations' => 'array',
            'academic_structure' => 'array',
            'study_tools' => 'array',
            'modules' => 'array',
            'public_grade_levels' => 'array',
        ];
    }

    public function owner(): HasOne
    {
        return $this->hasOne(User::class, 'tenant_id')->where('role', AccountRole::Owner)->where('workspace_delegate', false);
    }

    public function slugs(): HasMany
    {
        return $this->hasMany(TenantSlug::class);
    }

    protected static function booted(): void
    {
        static::created(function (Tenant $tenant): void {
            $tenant->slugs()->create(['slug' => $tenant->slug]);
        });
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'tenant_id');
    }

    public function studentProfiles(): HasMany
    {
        return $this->hasMany(StudentProfile::class, 'tenant_id');
    }

    public function schoolYears(): HasMany
    {
        return $this->hasMany(SchoolYear::class, 'tenant_id');
    }

    public function terms(): HasMany
    {
        return $this->hasMany(Term::class, 'tenant_id');
    }

    public function gradeLevels(): HasMany
    {
        return $this->hasMany(GradeLevel::class, 'tenant_id');
    }

    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class, 'tenant_id');
    }

    public function groups(): HasMany
    {
        return $this->hasMany(Group::class, 'tenant_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'tenant_id');
    }

    public function classSessions(): HasMany
    {
        return $this->hasMany(ClassSession::class, 'tenant_id');
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class, 'tenant_id');
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(Assessment::class, 'tenant_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'tenant_id');
    }

    public function contactLeads(): HasMany
    {
        return $this->hasMany(ContactLead::class, 'tenant_id');
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class, 'tenant_id');
    }
}
