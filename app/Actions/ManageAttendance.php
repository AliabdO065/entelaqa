<?php

namespace App\Actions;

use App\Models\ActivityLog;
use App\Models\AttendanceChange;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\PlatformAdmin;
use App\Models\StudentCard;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\AttendancePolicy;
use App\Support\InstructorAccess;
use App\Support\WorkspaceSlugs;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ManageAttendance
{
    public function active(ClassSession $session): bool
    {
        return $session->status === 'scheduled' && $session->attendance_opened_at && ! $session->attendance_closed_at
            && now()->gte($session->starts_at->subMinutes(config('attendance.open_early_minutes')))
            && $session->attendance_closes_at?->isFuture() && $session->ends_at->addMinutes(config('attendance.close_late_minutes'))->isFuture()
            && $session->group && ! $session->group->trashed() && $session->group->status === 'active';
    }

    public function window(User|PlatformAdmin $actor, ClassSession $session, bool $open): array
    {
        return DB::transaction(function () use ($actor, $session, $open): array {
            $session = $this->lock($actor, $session);
            if ($open) {
                if ($session->status !== 'scheduled' || $session->group->trashed() || $session->group->status !== 'active'
                    || now()->lt($session->starts_at->subMinutes(config('attendance.open_early_minutes'))) || now()->gte($session->ends_at->addMinutes(config('attendance.close_late_minutes')))) {
                    throw ValidationException::withMessages(['session' => __('attendance.window')]);
                }
                if ($this->active($session)) {
                    return ['saved' => true];
                }
                $session->attendance_opened_at = now();
                $session->attendance_closes_at = now()->addMinutes(config('attendance.window_minutes'))->min($session->ends_at->addMinutes(config('attendance.close_late_minutes')));
                $session->attendance_closed_at = null;
            } else {
                $session->attendance_closed_at = now();
            }
            $session->attendance_window_version++;
            $session->save();
            $this->audit($actor, $session->tenant_id, $open ? 'attendance.opened' : 'attendance.closed', 'class_session', $session->id);

            return ['saved' => true];
        });
    }

    public function lookup(User|PlatformAdmin $actor, ClassSession $session, array $data): array
    {
        return DB::transaction(function () use ($actor, $session, $data): array {
            $session = $this->lock($actor, $session);
            $this->requireOpen($session);
            $card = null;
            if (! empty($data['payload'])) {
                $identifier = $this->identifier($data['payload'], $session->tenant_id);
                $card = StudentCard::forTenant($session->tenant_id)->where('identifier', $identifier)->whereNull('revoked_at')->first();
                if (! $card) {
                    $this->unavailable();
                }
                $id = $card->student_profile_id;
            } else {
                $id = (int) ($data['student_id'] ?? 0);
            }
            $student = $this->eligible($session, $id);
            $existing = $student->attendanceRecords()->forTenant($session->tenant_id)->where('class_session_id', $session->id)->first();
            $ticket = Crypt::encryptString(json_encode(['tenant' => $session->tenant_id, 'session' => $session->id, 'student' => $student->id,
                'actor' => $actor::class.':'.$actor->id, 'card' => $card?->id, 'window' => $session->attendance_window_version,
                'expires' => min(now()->addMinutes(config('attendance.preview_minutes'))->timestamp, $session->attendance_closes_at->timestamp)], JSON_THROW_ON_ERROR));

            return ['ticket' => $ticket, 'student' => ['id' => $student->id, 'name' => ['ar' => $student->user->name_ar, 'en' => $student->user->name_en],
                'slug' => $student->slug, 'photo' => (bool) $student->photo_path],
                'existing' => $existing ? ['id' => $existing->id, 'status' => $existing->status->value, 'revision' => $existing->revision] : null];
        });
    }

    public function confirm(User|PlatformAdmin $actor, ClassSession $session, array $data): array
    {
        try {
            $ticket = json_decode(Crypt::decryptString($data['ticket']), true, 16, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['ticket' => __('attendance.preview')]);
        }

        return DB::transaction(function () use ($actor, $session, $data, $ticket): array {
            $session = $this->lock($actor, $session);
            $this->requireOpen($session);
            if (($ticket['actor'] ?? '') !== $actor::class.':'.$actor->id || ($ticket['tenant'] ?? 0) !== $session->tenant_id || ($ticket['session'] ?? 0) !== $session->id
                || ($ticket['window'] ?? 0) !== $session->attendance_window_version || ($ticket['expires'] ?? 0) <= now()->timestamp) {
                throw ValidationException::withMessages(['ticket' => __('attendance.preview')]);
            }
            $student = $this->eligible($session, (int) ($ticket['student'] ?? 0));
            if (($ticket['card'] ?? null) !== null && ! $student->cards()->forTenant($session->tenant_id)->whereKey($ticket['card'])->whereNull('revoked_at')->exists()) {
                $this->unavailable();
            }
            $record = AttendanceRecord::forTenant($session->tenant_id)->where('class_session_id', $session->id)->where('student_profile_id', $student->id)->lockForUpdate()->first();
            if ($record) {
                if ($record->status->value !== $data['status']) {
                    throw ValidationException::withMessages(['status' => __('attendance.existing')]);
                }

                return ['saved' => true, 'already_recorded' => true];
            }
            $record = (new AttendanceRecord)->forceFill(['tenant_id' => $session->tenant_id, 'class_session_id' => $session->id, 'student_profile_id' => $student->id,
                'status' => $data['status'], 'source' => ($ticket['card'] ?? null) ? 'qr' : 'manual', 'marked_at' => now(),
                $actor instanceof PlatformAdmin ? 'marked_by_admin_id' : 'marked_by_user_id' => $actor->id, 'revision' => 1]);
            $record->save();
            $this->change($actor, $record, null, 'recorded');
            $this->audit($actor, $session->tenant_id, 'attendance.recorded', 'attendance_record', $record->id);

            return ['saved' => true, 'already_recorded' => false];
        });
    }

    public function correct(User|PlatformAdmin $actor, ClassSession $session, AttendanceRecord $record, array $data): array
    {
        return DB::transaction(function () use ($actor, $session, $record, $data): array {
            $session = $this->lock($actor, $session);
            $record = AttendanceRecord::forTenant($session->tenant_id)->where('class_session_id', $session->id)->whereKey($record->id)->lockForUpdate()->firstOrFail();
            abort_if($record->revision !== (int) $data['expected_revision'], 409, __('attendance.conflict'));
            if ($record->status->value === $data['status']) {
                return ['saved' => true];
            }
            $previous = $record->status->value;
            $record->forceFill(['status' => $data['status'], 'revision' => $record->revision + 1, 'marked_at' => now(),
                'marked_by_user_id' => $actor instanceof User ? $actor->id : null, 'marked_by_admin_id' => $actor instanceof PlatformAdmin ? $actor->id : null])->save();
            $this->change($actor, $record, $previous, 'corrected', $data['reason']);
            $this->audit($actor, $session->tenant_id, 'attendance.corrected', 'attendance_record', $record->id);

            return ['saved' => true];
        });
    }

    public function rotate(User|PlatformAdmin $actor, StudentProfile $student): void
    {
        DB::transaction(function () use ($actor, $student): void {
            Tenant::withTrashed()->whereKey($student->tenant_id)->lockForUpdate()->firstOrFail();
            $student = StudentProfile::forTenant($student->tenant_id)->whereKey($student->id)->lockForUpdate()->firstOrFail();
            Gate::forUser(InstructorAccess::refreshActor($actor))->authorize('update', $student);
            if ($student->user->trashed() || $student->user->status->value !== 'active') {
                $this->unavailable();
            }
            $student->cards()->forTenant($student->tenant_id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            (new StudentCard)->forceFill(['tenant_id' => $student->tenant_id, 'student_profile_id' => $student->id, 'identifier' => bin2hex(random_bytes(16))])->save();
            $this->audit($actor, $student->tenant_id, 'student.card_rotated', 'student_profile', $student->id);
        });
    }

    private function identifier(string $payload, int $tenantId): string
    {
        if (preg_match('/\A[a-f0-9]{32}\z/', $payload)) {
            return $payload;
        }
        $parts = parse_url($payload);
        $origin = parse_url(config('app.url'));
        if (! $parts || isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])
            || (isset($parts['host']) && (strtolower($parts['host']) !== strtolower($origin['host'] ?? '') || ($parts['scheme'] ?? '') !== ($origin['scheme'] ?? '') || ($parts['port'] ?? null) !== ($origin['port'] ?? null)))
            || ! preg_match('~\A/([a-z0-9]+(?:-[a-z0-9]+)*)/qr/([a-f0-9]{32})\z~', $parts['path'] ?? '', $matches)) {
            $this->unavailable();
        }
        $tenant = app(WorkspaceSlugs::class)->resolve($matches[1]);
        if (! $tenant || $tenant->id !== $tenantId) {
            $this->unavailable();
        }

        return $matches[2];
    }

    private function lock(User|PlatformAdmin $actor, ClassSession $session): ClassSession
    {
        Tenant::withTrashed()->whereKey($session->tenant_id)->lockForUpdate()->firstOrFail();
        $session = ClassSession::forTenant($session->tenant_id)->whereKey($session->id)->lockForUpdate()->firstOrFail();
        Gate::forUser(InstructorAccess::refreshActor($actor))->authorize('manage', [AttendancePolicy::class, $session]);

        return $session;
    }

    private function requireOpen(ClassSession $session): void
    {
        if (! $this->active($session)) {
            throw ValidationException::withMessages(['session' => __('attendance.closed')]);
        }
    }

    private function eligible(ClassSession $session, int $id): StudentProfile
    {
        $student = StudentProfile::forTenant($session->tenant_id)->whereKey($id)->whereHas('user', fn ($q) => $q->whereNull('deleted_at')->where('status', 'active'))
            ->whereHas('enrollments', fn ($q) => $q->where('group_id', $session->group_id)->whereNull('left_at'))
            ->whereHas('rosterEntries', fn ($q) => $q->where('class_session_id', $session->id)->whereNull('withdrawn_at'))->with('user')->first();
        if (! $student) {
            $this->unavailable();
        }

        return $student;
    }

    private function unavailable(): never
    {
        throw ValidationException::withMessages(['student' => __('attendance.student')]);
    }

    private function change(User|PlatformAdmin $actor, AttendanceRecord $record, ?string $previous, string $kind, ?string $reason = null): void
    {
        (new AttendanceChange)->forceFill(['tenant_id' => $record->tenant_id, 'attendance_record_id' => $record->id, 'revision' => $record->revision, 'kind' => $kind,
            'previous_status' => $previous, 'status' => $record->status->value, 'source' => $kind === 'corrected' ? 'manual' : $record->source, 'reason' => $reason,
            $actor instanceof PlatformAdmin ? 'actor_admin_id' : 'actor_user_id' => $actor->id, 'occurred_at' => now()])->save();
    }

    private function audit(User|PlatformAdmin $actor, int $tenant, string $action, string $type, int $id): void
    {
        (new ActivityLog)->forceFill(['tenant_id' => $tenant, $actor instanceof PlatformAdmin ? 'actor_admin_id' : 'actor_user_id' => $actor->id,
            'action' => $action, 'subject_type' => $type, 'subject_id' => $id, 'occurred_at' => now()])->save();
    }
}
