<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClassSession extends TenantModel
{
    protected $hidden = ['meeting_url'];

    protected function casts(): array
    {
        return [
            'meeting_url' => 'encrypted',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'attendance_opened_at' => 'immutable_datetime',
            'attendance_closes_at' => 'immutable_datetime',
            'attendance_closed_at' => 'immutable_datetime',
            'attendance_window_version' => 'integer',
        ];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'group_id')->withTrashed();
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(GroupSchedule::class, 'group_schedule_id')->withTrashed();
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id')->withTrashed();
    }

    public function rosterEntries(): HasMany
    {
        return $this->hasMany(SessionRosterEntry::class, 'class_session_id');
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class, 'class_session_id');
    }
}
