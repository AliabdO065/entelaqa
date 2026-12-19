<?php

namespace App\Http\Controllers;

use App\Actions\ManageInstructorSalary;
use App\Enums\AccountRole;
use App\Http\Requests\SalaryRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\SalaryPolicy;
use App\Support\SalaryCalculator;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class SalaryController
{
    private function tenant(Request $r): Tenant
    {
        return $r->route('adminTenant') ?? app(TenantContext::class)->get();
    }

    private function base(Request $r): string
    {
        return $r->routeIs('admin.*') ? '/admin/tenants/'.$this->tenant($r)->id : '/'.$this->tenant($r)->slug;
    }

    private function teacher(Request $r, Tenant $tenant, int $id): User
    {
        return User::withTrashed()->where('tenant_id', $tenant->id)->where('role', 'instructor')->when($r->user() instanceof User && $r->user()->role === AccountRole::Instructor, fn ($q) => $q->whereKey($r->user()->id))->whereKey($id)->firstOrFail();
    }

    public function index(Request $r, SalaryCalculator $calculator)
    {
        $tenant = $this->tenant($r);
        Gate::authorize('read', [SalaryPolicy::class, $tenant]);
        $filters = $r->validate(['teacher' => ['nullable', 'integer'], 'month' => ['nullable', 'date_format:Y-m'], 'page' => ['nullable', 'integer', 'min:1']]);
        $month = $filters['month'] ?? now($tenant->timezone)->format('Y-m');
        $own = $r->user() instanceof User && $r->user()->role === AccountRole::Instructor;
        $teachers = User::withTrashed()->where('tenant_id', $tenant->id)->where('role', 'instructor')->when($own, fn ($q) => $q->whereKey($r->user()->id))->orderBy('id')->paginate(15)->withQueryString()->through(fn ($u) => ['id' => $u->id, 'name' => ['ar' => $u->name_ar, 'en' => $u->name_en]]);
        $id = $own ? $r->user()->id : ($filters['teacher'] ?? $teachers->first()['id'] ?? null);
        $teacher = $id ? $this->teacher($r, $tenant, (int) $id) : null;
        if ($teacher && ! $teachers->getCollection()->contains('id', $teacher->id)) {
            $teachers->setCollection($teachers->getCollection()->prepend(['id' => $teacher->id, 'name' => ['ar' => $teacher->name_ar, 'en' => $teacher->name_en]]));
        }
        $statement = null;
        $quote = null;
        $plan = null;
        if ($teacher) {
            $statement = DB::table('instructor_salary_statements as s')->join('finance_entries as e', fn ($j) => $j->on('e.tenant_id', '=', 's.tenant_id')->on('e.id', '=', 's.finance_entry_id'))->where('s.tenant_id', $tenant->id)->where('s.teacher_id', $teacher->id)->where('s.month', $month.'-01')->first(['s.basis', 's.rate', 's.units', 's.basis_amount', 's.amount', 'e.voided_at', 'e.paid_on']);
            $quote = $statement ? null : $calculator->quote($tenant, $teacher, $month);
            if ($quote) {
                unset($quote['sources']);
            }
            $plan = DB::table('instructor_salary_plans')->where('tenant_id', $tenant->id)->where('teacher_id', $teacher->id)->where('effective_month', $month.'-01')->first(['basis', 'rate', 'revision']);
        }

        if ($r->expectsJson()) {
            abort_unless(Gate::allows('manage', [SalaryPolicy::class, $tenant]), 403);

            return response()->json(['month' => $month, 'plan' => $plan])->header('Cache-Control', 'private, no-store');
        }

        return Inertia::render('InstructorSalary', ['teachers' => $teachers, 'teacher' => $teacher ? ['id' => $teacher->id, 'name' => ['ar' => $teacher->name_ar, 'en' => $teacher->name_en]] : null, 'quote' => $quote, 'statement' => $statement, 'plan' => $plan, 'month' => $month, 'closedMonth' => $month < now($tenant->timezone)->format('Y-m'), 'canManage' => Gate::allows('manage', [SalaryPolicy::class, $tenant]), 'base' => $this->base($r), 'management' => ['admin' => $r->routeIs('admin.*'), 'base' => $r->routeIs('admin.*') ? '/admin' : $this->base($r), 'name' => ['ar' => $tenant->name_ar, 'en' => $tenant->name_en]]]);
    }

    public function mutate(SalaryRequest $r, ManageInstructorSalary $action)
    {
        $action->run($r->user(), $r->tenant(), $r->route('salaryOperation'), $r->validated());

        return $r->expectsJson() ? response()->json(['saved' => true])->header('Cache-Control', 'private, no-store') : back(303);
    }
}
