<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\AssessmentResult;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Called only after staff Policy authorization; never used by the student portal. */
class StaffDashboardData
{
    public function platform(): array
    {
        $global = DB::table('platform_activity_logs')->selectRaw("CONCAT('platform-', id) AS event_id, NULL AS tenant_id, action, occurred_at");
        $tenant = DB::table('activity_logs')->selectRaw("CONCAT('tenant-', id) AS event_id, tenant_id, action, occurred_at");
        $global->orderByDesc('occurred_at')->orderByDesc('id')->limit(8);
        $tenant->orderByDesc('occurred_at')->orderByDesc('id')->limit(8);
        $sources = DB::query()->fromSub($global, 'platform_events')->unionAll(DB::query()->fromSub($tenant, 'tenant_events'));
        $events = DB::query()->fromSub($sources, 'events')->orderByDesc('occurred_at')->orderByDesc('event_id')->limit(8)->get();
        $tenants = Tenant::withTrashed()->whereKey($events->pluck('tenant_id')->filter()->unique())->get(['id', 'name_ar', 'name_en'])->keyBy('id');

        return ['attendance' => null, 'lessons' => [], 'grades' => [], 'activity' => $events->map(fn ($e) => $this->event($e->event_id, $e->action, CarbonImmutable::parse($e->occurred_at, 'UTC')->toIso8601String(),
            $e->tenant_id ? '/admin/tenants/'.$e->tenant_id : '/admin', $e->tenant_id ? $this->name($tenants->get($e->tenant_id)) : null))->all()];
    }

    public function workspace(Tenant $tenant, string $base): array
    {
        $counts = AttendanceRecord::forTenant($tenant)->whereHas('classSession', fn ($q) => $q->whereBetween('starts_at', [now()->subDays(30), now()]))
            ->selectRaw('status, COUNT(*) AS total')->groupBy('status')->get()->mapWithKeys(fn ($r) => [$r->status->value => (int) $r->total])->all();
        $present = ($counts['present'] ?? 0) + ($counts['late'] ?? 0);
        $total = $present + ($counts['absent'] ?? 0);
        $lessons = ClassSession::forTenant($tenant)->where('status', 'scheduled')->where('starts_at', '>=', now())->whereHas('group', fn ($q) => $q->where('status', 'active'))
            ->with('group')->orderBy('starts_at')->orderBy('id')->limit(5)->get();
        $grades = AssessmentResult::forTenant($tenant)->whereHas('assessment')->with(['assessment', 'studentProfile' => fn ($q) => $q->withTrashed()->with('user')])
            ->orderByDesc('graded_at')->orderByDesc('id')->limit(5)->get();
        $events = ActivityLog::forTenant($tenant)->orderByDesc('occurred_at')->orderByDesc('id')->limit(8)->get(['id', 'action', 'occurred_at']);

        return ['attendance' => ['rate' => $total ? Marks::decimal(intdiv($present * 10000 + intdiv($total, 2), $total)) : null, 'marked' => $total, 'days' => 30],
            'lessons' => $lessons->map(fn ($s) => ['id' => $s->id, 'title' => ['ar' => $s->title_ar, 'en' => $s->title_en], 'group' => $this->name($s->group),
                'date' => $s->starts_at->toIso8601String(), 'url' => $base.'/attendance/'.$s->id])->all(),
            'grades' => $grades->map(fn ($g) => ['id' => $g->id, 'title' => ['ar' => $g->assessment->title_ar, 'en' => $g->assessment->title_en],
                'name' => $this->name($g->studentProfile?->user), 'mark' => $g->mark, 'maximum' => $g->assessment->maximum_mark,
                'published' => $g->published_at?->lte(now()) && $g->assessment->results_published_at?->lte(now()), 'url' => $base.'/exams/'.$g->assessment_id])->all(),
            'activity' => $events->map(fn ($e) => $this->event('tenant-'.$e->id, $e->action, $e->occurred_at->toIso8601String(), str_starts_with($base, '/admin/') ? $base : $base.'/dashboard', null))->all()];
    }

    private function name(mixed $model): ?array
    {
        return $model ? ['ar' => $model->name_ar, 'en' => $model->name_en] : null;
    }

    private function event(string $id, string $action, string $date, string $url, ?array $workspace): array
    {
        $category = explode('.', $action)[0];

        return ['id' => $id, 'category' => in_array($category, ['student', 'workspace', 'assessment', 'attendance', 'academic', 'task', 'account', 'inquiry', 'site_settings', 'system'], true) ? $category : 'other',
            'date' => $date, 'url' => $url, 'workspace' => $workspace];
    }
}
