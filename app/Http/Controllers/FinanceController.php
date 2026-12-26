<?php

namespace App\Http\Controllers;

use App\Actions\AccrueStudentFees;
use App\Actions\ManageFinance;
use App\Http\Requests\FinanceRequest;
use App\Models\StudentProfile;
use App\Policies\FinancePolicy;
use App\Support\FinanceContext;
use App\Support\FinanceReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class FinanceController
{
    public function index(Request $request, FinanceReport $report)
    {
        $tenant = FinanceContext::tenant($request);
        Gate::authorize('view', [FinancePolicy::class, $tenant]);
        $filters = $request->validate(['month' => ['nullable', 'date_format:Y-m'], 'search' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'in:paid,unpaid,partial,unconfigured'], 'sort' => ['nullable', 'in:students,fnPlanColumn,fnDue,fnPaidTotal,fnBalance'], 'direction' => ['nullable', 'in:asc,desc']]);
        $filters['month'] ??= now($tenant?->timezone ?? 'Africa/Cairo')->format('Y-m');

        return Inertia::render('Finance', [...$report->data($tenant, $filters), 'filters' => $filters, 'base' => FinanceContext::base($request), 'platform' => ! $tenant, 'today' => now($tenant?->timezone ?? 'Africa/Cairo')->toDateString(), 'canManage' => Gate::allows('manage', [FinancePolicy::class, $tenant]),
            'management' => ['admin' => $request->routeIs('admin.*'), 'base' => $request->routeIs('admin.*') ? '/admin' : '/'.$tenant->slug, 'name' => $tenant ? ['ar' => $tenant->name_ar, 'en' => $tenant->name_en] : ['ar' => 'إدارة المنصة', 'en' => 'Platform administration']]]);
    }

    public function mutate(FinanceRequest $request, ManageFinance $action)
    {
        $tenant = FinanceContext::tenant($request);
        $op = $request->route('financeOperation');
        if ($op === 'sync') {
            abort_unless($tenant, 404);

            return response()->json(app(AccrueStudentFees::class)->batch($tenant, (int) $request->input('after', 0), $request->user()))->header('Cache-Control', 'private, no-store');
        }
        $action->run($request->user(), $tenant, $op, $request->validated(), $request->route('financeId') ? (int) $request->route('financeId') : null);

        return response()->json(['saved' => true])->header('Cache-Control', 'private, no-store');
    }

    public function charges(Request $request, FinanceReport $report)
    {
        $tenant = FinanceContext::tenant($request);
        abort_unless($tenant, 404);
        Gate::authorize('view', [FinancePolicy::class, $tenant]);
        $student = StudentProfile::withTrashed()->forTenant($tenant)->whereNull('purged_at')->whereKey($request->route('financeStudent'))->firstOrFail();

        return response()->json(['charges' => $report->charges($tenant, $student->id)])->header('Cache-Control', 'private, no-store');
    }
}
