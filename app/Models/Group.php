<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Group extends TenantModel
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['capacity' => 'integer'];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id')->withTrashed();
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(GroupSchedule::class);
    }

    public function schoolYear(): BelongsTo
    {
        return $this->belongsTo(SchoolYear::class, 'school_year_id')->withTrashed();
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class, 'term_id')->withTrashed();
    }

    public function gradeLevel(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class, 'grade_level_id')->withTrashed();
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id')->withTrashed();
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'group_id');
    }

    public function classSessions(): HasMany
    {
        return $this->hasMany(ClassSession::class, 'group_id');
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(Assessment::class, 'group_id');
    }

    public function taskGroups(): HasMany
    {
        return $this->hasMany(TaskGroup::class, 'group_id');
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(StudentProfile::class, 'enrollments', 'group_id', 'student_profile_id')->withPivot('tenant_id', 'joined_at', 'left_at')->withTimestamps();
    }

    public function tasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'task_groups', 'group_id', 'task_id')->withPivot('tenant_id')->withTimestamps();
    }
}
