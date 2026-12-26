<?php

namespace App\Actions;

use App\Enums\AccountRole;
use App\Models\ActivityLog;
use App\Models\ClassSession;
use App\Models\GradeLevel;
use App\Models\Group;
use App\Models\GroupSchedule;
use App\Models\PlatformAdmin;
use App\Models\SchoolYear;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\Term;
use App\Models\User;
use App\Policies\AcademicPolicy;
use App\Support\AcademicStructure;
use App\Support\InstructorAccess;
use App\Support\LessonTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ManageAcademics
{
    public const DEFINITIONS = ['school_years' => SchoolYear::class, 'terms' => Term::class, 'grade_levels' => GradeLevel::class, 'subjects' => Subject::class];

    public function run(User|PlatformAdmin $actor, Tenant $tenant, string $operation, array $data, mixed $record = null, ?string $definition = null): array
    {
        try {
            return DB::transaction(function () use ($actor, $tenant, $operation, $data, $record, $definition): array {
                $tenant = Tenant::withTrashed()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                Gate::forUser(InstructorAccess::refreshActor($actor))->authorize('manage', [AcademicPolicy::class, $tenant]);
                InstructorAccess::targets(InstructorAccess::refreshActor($actor), $tenant, $data);
                if ($actor instanceof User && $actor->role === AccountRole::Instructor) {
                    abort_if($definition || in_array($operation, ['timezone', 'structure'], true), 403);
                    // Adding lessons (recurring rules, generated occurrences, single lessons) is management-only.
                    abort_if(in_array($operation, ['schedule', 'generate', 'delete'], true) || ($operation === 'session' && ! $record), 403);
                    if ($record) {
                        abort_unless(InstructorAccess::permits(InstructorAccess::refreshActor($actor), $record), 404);
                    }
                    if ($operation === 'group') {
                        abort_unless((int) $data['teacher_id'] === $actor->id, 403);
                    }
                }
                if ($definition) {
                    $target = $this->definition($tenant, $definition, $data, $record, $operation);
                } elseif ($operation === 'timezone') {
                    $tenant->timezone = $data['timezone'];
                    $tenant->save();
                    $target = $tenant;
                } elseif ($operation === 'structure') {
                    $tenant->academic_structure = AcademicStructure::fromInput($data['preset'], $data['layers'] ?? []) ?: null;
                    $tenant->save();
                    $target = $tenant;
                } elseif ($operation === 'private') {
                    $target = $this->privateClass($actor, $tenant, (int) $data['student_profile_id']);
                } elseif ($operation === 'group') {
                    $target = $this->group($tenant, $data, $record);
                } elseif ($operation === 'enrollments') {
                    $target = $this->activeGroup($tenant, $record->id);
                    $students = StudentProfile::forTenant($tenant)->with('user')->whereKey($data['student_ids'])->orderBy('id')->get();
                    abort_unless($students->count() === count($data['student_ids']), 404);
                    foreach ($students as $student) {
                        app(ManageEnrollments::class)->set($target, $student, $data['action'] === 'enroll');
                    }
                } elseif ($operation === 'schedule') {
                    $target = $this->schedule($tenant, $this->activeGroup($tenant, $record->id), $data);
                } elseif ($operation === 'generate') {
                    $target = GroupSchedule::forTenant($tenant)->whereKey($record->id)->lockForUpdate()->firstOrFail();
                    $count = $this->generate($tenant, $target, $data);
                } elseif ($operation === 'session') {
                    $target = $this->session($tenant, $data, $record);
                } elseif (in_array($operation, ['archive', 'restore'], true)) {
                    $target = $record->newQuery()->withTrashed()->forTenant($tenant)->whereKey($record->id)->lockForUpdate()->firstOrFail();
                    if ($target instanceof Group) {
                        if ($operation === 'archive') {
                            $target->status = 'archived';
                            $target->save();
                            ClassSession::forTenant($tenant)->where('group_id', $target->id)->where('status', 'scheduled')->where('starts_at', '>', now())->update(['status' => 'cancelled', 'cancel_reason' => __('academic.inactive')]);
                        } else {
                            $target->status = 'active';
                            $target->save();
                        }
                    }
                    $operation === 'archive' ? $target->delete() : $target->restore();
                } elseif ($operation === 'delete') {
                    $target = $this->purge($tenant, $record);
                } else {
                    abort(404);
                }
                $this->audit($actor, $tenant, $operation, $target);

                return ['saved' => true, 'id' => $target->id, 'generated' => $count ?? null];
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                throw ValidationException::withMessages(['code' => __('academic.duplicate')]);
            }
            // A restrictive foreign key (finance, salary, assessment or task history) blocked a permanent delete.
            if ($operation === 'delete' && ($e->errorInfo[1] ?? null) === 1451) {
                throw ValidationException::withMessages(['delete' => __('academic.delete_history')]);
            }
            throw $e;
        }
    }

    /**
     * Owner-requested permanent deletion (2026-12-24, widened 2026-12-26) of a group or lesson.
     * The group's lessons, rosters, attendance, enrollments and target links go with it; students, exams,
     * tasks and their results stay. Money already tied to its lessons (per-lesson fees or salary items)
     * and files shared only with this group block deletion with a clear message instead of rewriting them.
     */
    private function purge(Tenant $tenant, mixed $record): Group|ClassSession
    {
        if ($record instanceof Group) {
            $group = Group::withTrashed()->forTenant($tenant)->whereKey($record->id)->lockForUpdate()->firstOrFail();
            $sessions = ClassSession::forTenant($tenant)->where('group_id', $group->id)->lockForUpdate()->pluck('id');
            $this->assertNoMoney($tenant, $sessions->all());
            if (DB::table('learning_resources')->where('tenant_id', $tenant->id)->where('audience_group_id', $group->id)->exists()) {
                throw ValidationException::withMessages(['delete' => __('academic.delete_files')]);
            }
            $this->removeLessons($tenant, $sessions->all());
            GroupSchedule::withTrashed()->forTenant($tenant)->where('group_id', $group->id)->forceDelete();
            foreach (['enrollments', 'task_groups', 'assessment_groups'] as $table) {
                DB::table($table)->where('tenant_id', $tenant->id)->where('group_id', $group->id)->delete();
            }
            DB::table('assessments')->where('tenant_id', $tenant->id)->where('group_id', $group->id)->update(['group_id' => null]);
            $group->forceDelete();

            return $group;
        }
        $session = ClassSession::forTenant($tenant)->whereKey($record->id)->lockForUpdate()->firstOrFail();
        $this->assertNoMoney($tenant, [$session->id]);
        $this->removeLessons($tenant, [$session->id]);

        return $session;
    }

    private function assertNoMoney(Tenant $tenant, array $sessions): void
    {
        if ($sessions && (DB::table('student_fee_charges')->where('tenant_id', $tenant->id)->whereIn('class_session_id', $sessions)->exists()
            || DB::table('instructor_salary_sources')->where('tenant_id', $tenant->id)->whereIn('class_session_id', $sessions)->exists())) {
            throw ValidationException::withMessages(['delete' => __('academic.delete_money')]);
        }
    }

    private function removeLessons(Tenant $tenant, array $sessions): void
    {
        if (! $sessions) {
            return;
        }
        $records = DB::table('attendance_records')->where('tenant_id', $tenant->id)->whereIn('class_session_id', $sessions)->pluck('id');
        DB::table('attendance_changes')->where('tenant_id', $tenant->id)->whereIn('attendance_record_id', $records)->delete();
        DB::table('attendance_records')->where('tenant_id', $tenant->id)->whereIn('id', $records)->delete();
        DB::table('session_roster_entries')->where('tenant_id', $tenant->id)->whereIn('class_session_id', $sessions)->delete();
        DB::table('class_sessions')->where('tenant_id', $tenant->id)->whereIn('id', $sessions)->delete();
    }

    /** A structure item can be deleted permanently once no group, term or student uses it. */
    private function purgeDefinition(Tenant $tenant, string $kind, mixed $target): mixed
    {
        $column = ['school_years' => 'school_year_id', 'terms' => 'term_id', 'grade_levels' => 'grade_level_id', 'subjects' => 'subject_id'][$kind];
        $used = DB::table('groups')->where('tenant_id', $tenant->id)->where($column, $target->id)->exists()
            || ($kind === 'school_years' && DB::table('terms')->where('tenant_id', $tenant->id)->where('school_year_id', $target->id)->exists())
            || ($kind === 'grade_levels' && DB::table('student_profiles')->where('tenant_id', $tenant->id)->whereNull('purged_at')->where('grade_level_id', $target->id)->exists());
        if ($used) {
            throw ValidationException::withMessages(['delete' => __('academic.delete_in_use')]);
        }
        // A deleted student's tombstone keeps no level.
        if ($kind === 'grade_levels') {
            DB::table('student_profiles')->where('tenant_id', $tenant->id)->whereNotNull('purged_at')->where('grade_level_id', $target->id)->update(['grade_level_id' => null]);
        }
        $target->forceDelete();

        return $target;
    }

    private function definition(Tenant $tenant, string $kind, array $data, mixed $record, string $operation): mixed
    {
        $class = self::DEFINITIONS[$kind] ?? abort(404);
        $target = $record ? $class::withTrashed()->forTenant($tenant)->whereKey($record->id)->lockForUpdate()->firstOrFail() : new $class;
        if (in_array($operation, ['archive', 'restore'], true)) {
            $operation === 'archive' ? $target->delete() : $target->restore();

            return $target;
        }
        if ($operation === 'delete') {
            return $this->purgeDefinition($tenant, $kind, $target);
        }
        if ($target->trashed()) {
            throw ValidationException::withMessages(['name_ar' => __('academic.inactive')]);
        }
        $fields = in_array($kind, ['school_years', 'terms'], true) ? ['name_ar', 'name_en', 'starts_on', 'ends_on', 'school_year_id'] : ['name_ar', 'name_en', 'code', 'position'];
        if ($kind === 'terms') {
            $year = SchoolYear::forTenant($tenant)->findOrFail($data['school_year_id']);
            $this->within($data['starts_on'], $data['ends_on'], $year->starts_on->format('Y-m-d'), $year->ends_on->format('Y-m-d'));
        }
        if ($record && in_array($kind, ['school_years', 'terms'], true)) {
            foreach (['starts_on', 'ends_on'] as $field) {
                if ($target->$field->format('Y-m-d') !== $data[$field] && ($target->groups()->withTrashed()->exists() || ($target instanceof SchoolYear && $target->terms()->withTrashed()->exists()))) {
                    throw ValidationException::withMessages([$field => __('academic.history')]);
                }
            }
            if ($target instanceof Term && $target->school_year_id !== (int) $data['school_year_id'] && $target->groups()->withTrashed()->exists()) {
                throw ValidationException::withMessages(['school_year_id' => __('academic.history')]);
            }
        }
        $target->forceFill(['tenant_id' => $tenant->id, ...Arr::only($data, $fields)])->save();

        return $target;
    }

    private function group(Tenant $tenant, array $data, ?Group $group): Group
    {
        $target = $group ? $this->activeGroup($tenant, $group->id) : new Group;
        // A layer the workspace switched off keeps an edited group's value, or uses the hidden default record.
        foreach (['school_year_id' => 'school_years', 'grade_level_id' => 'grade_levels', 'subject_id' => 'subjects', 'term_id' => 'terms'] as $field => $layer) {
            if (! AcademicStructure::enabled($tenant, $layer)) {
                $data[$field] = $group ? $target->$field : ($layer === 'terms' ? null : AcademicStructure::defaultId($tenant, $layer));
            }
        }
        if (! empty($data['term_id']) && ! Term::forTenant($tenant)->where('school_year_id', $data['school_year_id'])->whereKey($data['term_id'])->exists()) {
            throw ValidationException::withMessages(['term_id' => __('academic.invalid')]);
        }
        if ($group) {
            if ($target->teacher_id != $data['teacher_id'] && $target->enrollments()->whereNull('left_at')->exists()) {
                throw ValidationException::withMessages(['teacher_id' => __('team.enrollment_teacher')]);
            }
            foreach (['school_year_id', 'term_id', 'teacher_id', 'subject_id', 'grade_level_id'] as $field) {
                if ($target->$field != ($data[$field] ?? null) && ($target->classSessions()->exists() || $target->schedules()->withTrashed()->exists() || $target->assessments()->withTrashed()->exists())) {
                    throw ValidationException::withMessages([$field => __('academic.history')]);
                }
            }
            $count = $target->enrollments()->whereNull('left_at')->whereHas('studentProfile')->count();
            if (! empty($data['capacity']) && $count > $data['capacity']) {
                throw ValidationException::withMessages(['capacity' => __('academic.capacity')]);
            }
        }
        $target->forceFill(['tenant_id' => $tenant->id, ...Arr::only($data, ['name_ar', 'name_en', 'school_year_id', 'term_id', 'subject_id', 'grade_level_id', 'teacher_id', 'capacity', 'location', 'description_ar', 'description_en'])])->save();

        return $target;
    }

    /**
     * One-click private (one-to-one) class for a student: reuses the student's active private class or creates one
     * with capacity 1 for the student's responsible teacher, then enrolls the student. Lessons are then added as usual.
     */
    private function privateClass(User|PlatformAdmin $actor, Tenant $tenant, int $studentId): Group
    {
        $student = StudentProfile::forTenant($tenant)->with('user')->whereKey($studentId)->firstOrFail();
        $existing = Group::forTenant($tenant)->where('private_student_profile_id', $student->id)->lockForUpdate()->orderBy('id')->first();
        if ($existing) {
            return $existing;
        }
        $teacher = $student->assigned_teacher_user_id && User::forTenant($tenant)->whereKey($student->assigned_teacher_user_id)->where('status', 'active')->exists()
            ? $student->assigned_teacher_user_id
            : ($actor instanceof User ? $actor->id : User::forTenant($tenant)->where('role', 'owner')->where('workspace_delegate', false)->value('id'));
        abort_unless($teacher, 422);
        $data = ['name_ar' => mb_substr($student->user->name_ar, 0, 100), 'name_en' => $student->user->name_en ? mb_substr($student->user->name_en, 0, 100) : null, 'teacher_id' => $teacher, 'capacity' => 1,
            'grade_level_id' => $student->grade_level_id];
        foreach (['school_year_id' => 'school_years', 'grade_level_id' => 'grade_levels', 'subject_id' => 'subjects'] as $field => $layer) {
            $data[$field] = ($field === 'grade_level_id' && $data[$field] && AcademicStructure::enabled($tenant, $layer)) ? $data[$field] : AcademicStructure::defaultId($tenant, $layer);
        }
        $group = (new Group)->forceFill(['tenant_id' => $tenant->id, ...$data, 'term_id' => null, 'status' => 'active', 'private_student_profile_id' => $student->id]);
        $group->save();
        app(ManageEnrollments::class)->set($group, $student, true);

        return $group;
    }

    private function schedule(Tenant $tenant, Group $group, array $data): GroupSchedule
    {
        $this->bounds($group, $data['effective_from'], $data['effective_until']);
        $location = trim($data['location'] ?? $group->location ?? '');
        $conflict = $this->conflictingRules($tenant, $group, $location)->where('weekday', $data['weekday'])
            ->where('effective_from', '<=', $data['effective_until'])->where('effective_until', '>=', $data['effective_from'])
            ->where('local_start', '<', $data['local_end'])->where('local_end', '>', $data['local_start'])
            ->where('timezone', $tenant->timezone)->where(function ($q) use ($group, $location) {
                $q->where('group_id', $group->id)->orWhereHas('group', fn ($q) => $q->where('teacher_id', $group->teacher_id));
                if ($location !== '') {
                    $q->orWhere('location', $location);
                }
            })->exists();
        if ($conflict) {
            throw ValidationException::withMessages(['local_start' => __('academic.conflict')]);
        }

        $rule = (new GroupSchedule)->forceFill(['tenant_id' => $tenant->id, 'group_id' => $group->id, 'timezone' => $tenant->timezone,
            ...Arr::only($data, ['weekday', 'local_start', 'local_end', 'effective_from', 'effective_until', 'topic_ar', 'topic_en', 'meeting_url']), 'location' => $location ?: null]);
        $rule->save();

        return $rule;
    }

    private function generate(Tenant $tenant, GroupSchedule $rule, array $data): int
    {
        $group = $this->activeGroup($tenant, $rule->group_id);
        $from = CarbonImmutable::parse($data['from'], 'UTC');
        $until = CarbonImmutable::parse($data['until'], 'UTC');
        if ($from->diffInDays($until) > 89) {
            throw ValidationException::withMessages(['until' => __('academic.dates')]);
        }
        $this->within($data['from'], $data['until'], $rule->effective_from->format('Y-m-d'), $rule->effective_until->format('Y-m-d'));
        $count = 0;
        for ($date = $from; $date->lte($until); $date = $date->addDay()) {
            if ($date->isoWeekday() !== $rule->weekday) {
                continue;
            }
            $day = $date->format('Y-m-d');
            if (ClassSession::forTenant($tenant)->where('group_schedule_id', $rule->id)->where('occurrence_date', $day)->exists()) {
                continue;
            }
            $start = LessonTime::utc($day, $rule->local_start, $rule->timezone);
            $end = LessonTime::utc($day, $rule->local_end, $rule->timezone);
            if ($start->isPast()) {
                throw ValidationException::withMessages(['from' => __('academic.history')]);
            }
            $this->checkConflict($tenant, $group, $start, $end, $rule->location, null, $rule->id);
            $session = (new ClassSession)->forceFill(['tenant_id' => $tenant->id, 'group_id' => $group->id, 'group_schedule_id' => $rule->id, 'occurrence_date' => $day,
                'title_ar' => $rule->topic_ar, 'title_en' => $rule->topic_en, 'starts_at' => $start, 'ends_at' => $end, 'teacher_id' => $group->teacher_id,
                'meeting_url' => $rule->meeting_url, 'timezone' => $rule->timezone, 'location' => $rule->location, 'status' => 'scheduled']);
            $session->save();
            $this->snapshot($session);
            $count++;
        }

        return $count;
    }

    private function session(Tenant $tenant, array $data, ?ClassSession $record): ClassSession
    {
        $group = $this->activeGroup($tenant, (int) $data['group_id']);
        $target = $record ? ClassSession::forTenant($tenant)->whereKey($record->id)->lockForUpdate()->firstOrFail() : new ClassSession;
        if ($record && $target->group_id !== $group->id) {
            throw ValidationException::withMessages(['group_id' => __('academic.history')]);
        }
        $zone = $target->timezone ?? $tenant->timezone;
        $start = LessonTime::utc($data['date'], $data['local_start'], $zone);
        $end = LessonTime::utc($data['date'], $data['local_end'], $zone);
        $this->bounds($group, $data['date'], $data['date']);
        if ($record && ($target->starts_at->isPast() || $target->attendanceRecords()->exists())) {
            if (! $start->equalTo($target->starts_at) || ! $end->equalTo($target->ends_at) || $data['status'] !== 'completed' || $end->isFuture()) {
                throw ValidationException::withMessages(['date' => __('academic.history')]);
            }
        } elseif ($start->isPast()) {
            throw ValidationException::withMessages(['date' => __('academic.history')]);
        }
        if ($data['status'] === 'completed' && $end->isFuture()) {
            throw ValidationException::withMessages(['status' => __('academic.invalid')]);
        }
        $location = trim($data['location'] ?? $group->location ?? '');
        if ($data['status'] !== 'cancelled') {
            $this->checkConflict($tenant, $group, $start, $end, $location ?: null, $target->id, $target->group_schedule_id);
        }
        $target->forceFill(['tenant_id' => $tenant->id, 'group_id' => $group->id, 'teacher_id' => $target->teacher_id ?? $group->teacher_id, 'timezone' => $zone,
            'starts_at' => $start, 'ends_at' => $end, 'location' => $location ?: null, ...Arr::only($data, ['title_ar', 'title_en', 'status', 'meeting_url']),
            'cancel_reason' => $data['status'] === 'cancelled' ? ($data['cancel_reason'] ?? null) : null])->save();
        if (! $record) {
            $this->snapshot($target);
        }

        return $target;
    }

    private function checkConflict(Tenant $tenant, Group $group, CarbonImmutable $start, CarbonImmutable $end, ?string $location, ?int $except = null, ?int $exceptRule = null): void
    {
        $rules = $this->conflictingRules($tenant, $group, $location)
            ->when($exceptRule, fn ($q) => $q->where('id', '!=', $exceptRule))
            ->where('effective_from', '<=', $end->addDay()->format('Y-m-d'))->where('effective_until', '>=', $start->subDay()->format('Y-m-d'))->get();
        foreach ($rules as $rule) {
            $dates = array_unique([$start->setTimezone($rule->timezone)->format('Y-m-d'), $end->setTimezone($rule->timezone)->format('Y-m-d')]);
            foreach ($dates as $date) {
                if ($date < $rule->effective_from->format('Y-m-d') || $date > $rule->effective_until->format('Y-m-d') || CarbonImmutable::parse($date, 'UTC')->isoWeekday() !== $rule->weekday) {
                    continue;
                }
                if (LessonTime::utc($date, $rule->local_start, $rule->timezone)->lt($end) && LessonTime::utc($date, $rule->local_end, $rule->timezone)->gt($start)) {
                    throw ValidationException::withMessages(['local_start' => __('academic.conflict')]);
                }
            }
        }
        $studentIds = $group->enrollments()->whereNull('left_at')->whereHas('studentProfile')->pluck('student_profile_id');
        // Internal availability check only: do not expose another instructor's lesson,
        // but do reject a shared room collision across the whole explicit tenant.
        $conflict = ClassSession::withoutGlobalScope('instructor')->where('class_sessions.tenant_id', $tenant->id)->where('status', '!=', 'cancelled')->when($except, fn ($q) => $q->where('id', '!=', $except))
            ->where('starts_at', '<', $end)->where('ends_at', '>', $start)->where(function ($q) use ($group, $location, $studentIds) {
                $q->where('group_id', $group->id)->orWhere('teacher_id', $group->teacher_id)->orWhereNull('teacher_id');
                if ($location) {
                    $q->orWhere('location', $location);
                }
                if ($studentIds->isNotEmpty()) {
                    $q->orWhereHas('rosterEntries', fn ($q) => $q->withoutGlobalScope('instructor')->whereNull('withdrawn_at')->whereIn('student_profile_id', $studentIds));
                }
            })->exists();
        if ($conflict) {
            throw ValidationException::withMessages(['local_start' => __('academic.conflict')]);
        }
    }

    private function conflictingRules(Tenant $tenant, Group $group, ?string $location): Builder
    {
        return GroupSchedule::withoutGlobalScope('instructor')->where('group_schedules.tenant_id', $tenant->id)
            ->whereHas('group', fn ($q) => $q->withoutGlobalScope('instructor')->where('status', 'active'))
            ->where(function ($q) use ($group, $location) {
                $q->where('group_id', $group->id)->orWhereHas('group', fn ($g) => $g->withoutGlobalScope('instructor')->where('teacher_id', $group->teacher_id));
                if ($location) {
                    $q->orWhere('location', $location);
                }
            });
    }

    private function snapshot(ClassSession $session): void
    {
        $ids = $session->group->enrollments()->forTenant($session->tenant_id)->whereNull('left_at')->whereHas('studentProfile', fn ($q) => $q->whereHas('user', fn ($q) => $q->whereNull('deleted_at')->where('status', 'active')))->pluck('student_profile_id');
        if ($ids->isNotEmpty()) {
            DB::table('session_roster_entries')->insert($ids->map(fn ($id) => ['tenant_id' => $session->tenant_id, 'class_session_id' => $session->id, 'student_profile_id' => $id, 'created_at' => now(), 'updated_at' => now()])->all());
        }
    }

    private function activeGroup(Tenant $tenant, int $id): Group
    {
        return Group::forTenant($tenant)->where('status', 'active')->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    private function bounds(Group $group, string $from, string $until): void
    {
        $group->loadMissing(['schoolYear', 'term']);
        $this->within($from, $until, $group->schoolYear?->starts_on?->format('Y-m-d') ?? '9999-01-01', $group->schoolYear?->ends_on?->format('Y-m-d') ?? '0001-01-01');
        if ($group->term_id) {
            $this->within($from, $until, $group->term?->starts_on?->format('Y-m-d') ?? '9999-01-01', $group->term?->ends_on?->format('Y-m-d') ?? '0001-01-01');
        }
    }

    private function within(string $from, string $until, string $start, string $end): void
    {
        if ($from < $start || $until > $end) {
            throw ValidationException::withMessages(['date' => __('academic.dates')]);
        }
    }

    private function audit(User|PlatformAdmin $actor, Tenant $tenant, string $operation, mixed $target): void
    {
        (new ActivityLog)->forceFill(['tenant_id' => $tenant->id, $actor instanceof PlatformAdmin ? 'actor_admin_id' : 'actor_user_id' => $actor->id,
            'action' => 'academic.'.$operation, 'subject_type' => $target->getTable(), 'subject_id' => $target->id, 'occurred_at' => now()])->save();
    }
}
