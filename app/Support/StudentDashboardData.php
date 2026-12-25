<?php

namespace App\Support;

use App\Models\AssessmentAttempt;
use App\Models\AssessmentRecipient;
use App\Models\AssessmentResult;
use App\Models\AttendanceRecord;
use App\Models\SessionRosterEntry;
use App\Models\StudentProfile;
use App\Models\TaskAssignment;

class StudentDashboardData
{
    public function forStudent(StudentProfile $student, string $base, string $profile): array
    {
        $tenant = $student->tenant_id;
        $grades = AssessmentResult::forTenant($tenant)->where('student_profile_id', $student->id)->where('assessment_results.published_at', '<=', now())
            ->whereHas('assessment', fn ($q) => $q->where('status', '!=', 'archived')->where('results_published_at', '<=', now()));
        $recent = (clone $grades)->with('assessment')->orderByDesc('graded_at')->orderByDesc('id')->limit(6)->get();
        $totals = (clone $grades)->join('assessments as paper', function ($join) {
            $join->on('paper.id', '=', 'assessment_results.assessment_id')->on('paper.tenant_id', '=', 'assessment_results.tenant_id');
        })
            ->where('assessment_results.mark', '>=', 0)->whereColumn('assessment_results.mark', '<=', 'paper.maximum_mark')->where('paper.maximum_mark', '>', 0)
            ->selectRaw('COUNT(*) AS total, SUM(assessment_results.mark) AS marks, SUM(paper.maximum_mark) AS maxima')->first();
        $maximumUnits = Marks::units((string) ($totals->maxima ?? '0'));
        $average = $totals->total && $maximumUnits > 0 ? Marks::decimal(intdiv(Marks::units((string) $totals->marks) * 10000 + intdiv($maximumUnits, 2), $maximumUnits)) : null;
        $availableQuery = AssessmentRecipient::forTenant($tenant)->where('student_profile_id', $student->id)->whereNull('revoked_at')
            ->whereHas('assessment', fn ($q) => $q->where('mode', 'online')->whereIn('status', ['scheduled', 'open'])->where('published_at', '<=', now())->where('opens_at', '<=', now())->where('closes_at', '>', now()))
            ->with('assessment');
        $availableCount = (clone $availableQuery)->count();
        $available = $availableQuery->orderByDesc('id')->limit(5)->get();
        $history = AssessmentAttempt::forTenant($tenant)->where('student_profile_id', $student->id)->whereHas('assessment', fn ($q) => $q->where('published_at', '<=', now())->whereNotIn('status', ['draft', 'archived'])
            ->whereHas('recipients', fn ($r) => $r->where('student_profile_id', $student->id)->whereNull('revoked_at')))->with('assessment')->orderByDesc('id')->limit(5)->get();
        $lessons = SessionRosterEntry::forTenant($tenant)->where('student_profile_id', $student->id)->whereNull('withdrawn_at')
            // Keep a lesson visible until it ends, so its join link remains available while it is in progress.
            ->whereHas('classSession', fn ($q) => $q->where('status', 'scheduled')->where('ends_at', '>', now())->whereHas('group', fn ($g) => $g->where('status', 'active')
                ->whereHas('enrollments', fn ($e) => $e->where('student_profile_id', $student->id)->whereNull('left_at'))))
            ->join('class_sessions as lesson', function ($join) {
                $join->on('lesson.id', '=', 'session_roster_entries.class_session_id')->on('lesson.tenant_id', '=', 'session_roster_entries.tenant_id');
            })
            ->select('session_roster_entries.*')->with('classSession.group')->orderBy('lesson.starts_at')->limit(4)->get();
        $attendance = AttendanceRecord::forTenant($tenant)->where('student_profile_id', $student->id)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->get()->mapWithKeys(fn ($r) => [$r->status->value => (int) $r->total])->all();
        $tasks = TaskAssignment::forTenant($tenant)->where('student_profile_id', $student->id)->whereNull('revoked_at')
            ->whereHas('task', fn ($q) => $q->where('status', 'published')->where('published_at', '<=', now()));
        $progress = (clone $tasks)->selectRaw('progress_status, COUNT(*) AS total')->groupBy('progress_status')->pluck('total', 'progress_status')->map(fn ($v) => (int) $v)->all();
        $current = (clone $tasks)->where('progress_status', '!=', 'done')->join('tasks as work', function ($join) {
            $join->on('work.id', '=', 'task_assignments.task_id')->on('work.tenant_id', '=', 'task_assignments.tenant_id');
        })
            ->select('task_assignments.*')->with('task')->orderByRaw('work.due_at IS NULL')->orderBy('work.due_at')->orderByDesc('task_assignments.id')->limit(5)->get();
        $name = fn ($m) => ['ar' => $m->title_ar, 'en' => $m->title_en];

        $identifier = $student->cards()->forTenant($tenant)->whereNull('revoked_at')->value('identifier');

        return ['average' => $average, 'graded_count' => (int) $totals->total, 'available_count' => $availableCount,
            'grades' => $recent->map(fn ($r) => ['id' => $r->id, 'title' => $name($r->assessment), 'mark' => $r->mark, 'maximum' => $r->assessment->maximum_mark,
                'percent' => Marks::units($r->assessment->maximum_mark) > 0 && Marks::units($r->mark) <= Marks::units($r->assessment->maximum_mark) ? (int) intdiv(Marks::units($r->mark) * 100, Marks::units($r->assessment->maximum_mark)) : null,
                'date' => $r->graded_at->toIso8601String(), 'url' => $base.'/exams/'.$r->assessment_id])->all(),
            'exams' => $available->map(fn ($r) => ['id' => $r->assessment_id, 'title' => $name($r->assessment), 'date' => $r->assessment->closes_at->toIso8601String(), 'url' => $base.'/exams/'.$r->assessment_id])->all(),
            'history' => $history->map(fn ($a) => ['id' => $a->id, 'title' => $name($a->assessment), 'status' => $a->status->value, 'number' => $a->attempt_number, 'url' => $base.'/exams/'.$a->assessment_id.'/attempts/'.$a->id])->all(),
            'lessons' => $lessons->map(fn ($r) => ['id' => $r->class_session_id, 'title' => $name($r->classSession), 'group' => ['ar' => $r->classSession->group->name_ar, 'en' => $r->classSession->group->name_en],
                'date' => $r->classSession->starts_at->toIso8601String(), 'location' => $r->classSession->location, 'join_url' => $r->classSession->meeting_url ? $base.'/sessions/'.$r->class_session_id.'/join' : null])->all(),
            'attendance' => $attendance, 'progress' => $progress,
            'tasks' => $current->map(fn ($a) => ['id' => $a->id, 'title' => $name($a->task), 'status' => $a->progress_status, 'priority' => $a->task->priority,
                'date' => $a->task->due_at?->toIso8601String(), 'url' => $base.'/tasks/'.$a->task_id])->all(),
            'qr' => $identifier ? rtrim(config('app.url'), '/').$base.'/qr/'.$identifier : null, 'profile_url' => $profile];
    }
}
