<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class StudentProfile extends TenantModel
{
    use SoftDeletes;

    protected $hidden = ['teacher_notes', 'user_role', 'guardian_name', 'guardian_mobile', 'photo_path'];

    protected function casts(): array
    {
        return ['tenant_id' => 'integer', 'user_id' => 'integer', 'assigned_teacher_user_id' => 'integer', 'guardian_name' => 'encrypted', 'guardian_mobile' => 'encrypted'];
    }

    protected static function booted(): void
    {
        static::created(fn (self $student) => $student->slugs()->create(['tenant_id' => $student->tenant_id, 'slug' => $student->slug]));
        static::created(fn (self $student) => (new StudentCard)->forceFill(['tenant_id' => $student->tenant_id, 'student_profile_id' => $student->id, 'identifier' => bin2hex(random_bytes(16))])->save());
    }

    public function cards(): HasMany
    {
        return $this->hasMany(StudentCard::class);
    }

    public function slugs(): HasMany
    {
        return $this->hasMany(StudentSlug::class);
    }

    public function gradeLevel(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function assignedTeacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_teacher_user_id')->withTrashed();
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'student_profile_id');
    }

    public function rosterEntries(): HasMany
    {
        return $this->hasMany(SessionRosterEntry::class, 'student_profile_id');
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class, 'student_profile_id');
    }

    public function assessmentRecipients(): HasMany
    {
        return $this->hasMany(AssessmentRecipient::class, 'student_profile_id');
    }

    public function assessmentAttempts(): HasMany
    {
        return $this->hasMany(AssessmentAttempt::class, 'student_profile_id');
    }

    public function assessmentResults(): HasMany
    {
        return $this->hasMany(AssessmentResult::class, 'student_profile_id');
    }

    public function taskAssignments(): HasMany
    {
        return $this->hasMany(TaskAssignment::class, 'student_profile_id');
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'enrollments', 'student_profile_id', 'group_id')->withPivot('tenant_id', 'joined_at', 'left_at')->withTimestamps();
    }
}
