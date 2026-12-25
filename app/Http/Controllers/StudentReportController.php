<?php

namespace App\Http\Controllers;

use App\Enums\AccountRole;
use App\Http\Requests\StudentReportRequest;
use App\Models\ActivityLog;
use App\Models\PlatformAdmin;
use App\Models\StudentProfile;
use App\Models\StudentReport;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\StudentReportPolicy;
use App\Support\DirectorySearch;
use App\Support\InstructorAccess;
use App\Support\PrivateUploadLimit;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class StudentReportController
{
    private function tenant(Request $r): Tenant
    {
        return $r->route('adminTenant') ?? app(TenantContext::class)->get();
    }

    private function base(Request $r): string
    {
        return $r->routeIs('admin.*') ? '/admin/tenants/'.$this->tenant($r)->id : '/'.$this->tenant($r)->slug;
    }

    private function audience(Request $r)
    {
        $q = StudentReport::withTrashed()->forTenant($this->tenant($r));
        if ($r->user() instanceof User && $r->user()->role === AccountRole::Student) {
            $q->whereHas('student', fn ($s) => $s->whereNull('deleted_at')->where('user_id', $r->user()->id))->whereNull('student_reports.deleted_at');
        }

        return $q;
    }

    public function index(Request $r)
    {
        $tenant = $this->tenant($r);
        Gate::authorize('inspect', [StudentReportPolicy::class, $tenant]);
        $staff = Gate::allows('manage', [StudentReportPolicy::class, $tenant]);
        $filters = $r->validate(['search' => ['nullable', 'string', 'max:100'], 'archived' => ['nullable', 'boolean'], 'page' => ['nullable', 'integer', 'min:1']]);
        $q = $this->audience($r)->with('student.user');
        $q->when($staff && $r->boolean('archived'), fn ($q) => $q->whereNotNull('student_reports.deleted_at'), fn ($q) => $q->whereNull('student_reports.deleted_at'));
        if ($term = $filters['search'] ?? null) {
            $q->where(fn ($q) => $q->where('title', 'like', '%'.addcslashes($term, '%_\\').'%')->orWhereHas('student.user', fn ($u) => DirectorySearch::text($u, $term)));
        }$base = $this->base($r);
        $student = ! $staff ? $r->user()->studentProfile : null;

        return Inertia::render('StudentReports', ['records' => $q->latest('id')->paginate(15)->withQueryString()->through(fn ($row) => ['id' => $row->id, 'title' => $row->title, 'reported_on' => $row->reported_on->toDateString(), 'filename' => $row->original_name, 'size' => $row->size, 'archived' => $row->trashed(), 'student' => ['ar' => $row->student->user->name_ar, 'en' => $row->student->user->name_en], 'guardian' => $staff ? ['name' => $row->student->guardian_name, 'mobile' => $row->student->guardian_mobile] : null, 'download_url' => $base.'/resources/reports/'.$row->id.'/download']), 'filters' => $filters, 'base' => $base, 'canManage' => $staff, 'maxUploadBytes' => PrivateUploadLimit::bytes(), 'management' => ['admin' => $r->routeIs('admin.*'), 'base' => $r->routeIs('admin.*') ? '/admin' : $base, 'name' => ['ar' => $tenant->name_ar, 'en' => $tenant->name_en], 'student_base' => $student ? '/'.$tenant->slug.'/'.$student->slug : null]]);
    }

    public function candidates(Request $r)
    {
        $tenant = $this->tenant($r);
        Gate::authorize('manage', [StudentReportPolicy::class, $tenant]);
        $r->validate(['search' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']]);
        $q = StudentProfile::forTenant($tenant)->with('user');
        if ($term = $r->input('search')) {
            $q->whereHas('user', fn ($u) => DirectorySearch::text($u, $term));
        }

        return response()->json($q->latest('id')->paginate(15)->withQueryString()->through(fn ($s) => ['id' => $s->id, 'name' => ['ar' => $s->user->name_ar, 'en' => $s->user->name_en]]))->header('Cache-Control', 'private, no-store');
    }

    private function locked(Request $r)
    {
        $t = Tenant::withTrashed()->whereKey($this->tenant($r)->id)->lockForUpdate()->firstOrFail();
        $actor = $r->user()->fresh();
        abort_unless($actor && $actor->auth_version === $r->user()->auth_version, 403);
        Gate::forUser($actor)->authorize('manage', [StudentReportPolicy::class, $t]);

        return [$t, $actor];
    }

    public function store(StudentReportRequest $r)
    {
        $path = null;
        try {
            DB::transaction(function () use ($r, &$path) {
                [$tenant,$actor] = $this->locked($r);
                $student = StudentProfile::forTenant($tenant)->whereKey($r->validated('student_profile_id'))->firstOrFail();
                abort_unless(InstructorAccess::permits($actor, $student), 404);
                $size = $r->file('file')->getSize();
                $used = DB::table('student_reports')->where('tenant_id', $tenant->id)->sum('size') + DB::table('learning_resources')->where('tenant_id', $tenant->id)->sum('size');
                if ($used + $size > PrivateUploadLimit::quota()) {
                    throw ValidationException::withMessages(['file' => __('resources.quota')]);
                }$file = $r->file('file');
                $path = $file->store('tenants/'.$tenant->id.'/reports', 'local');
                abort_unless($path, 503);
                $name = mb_substr(preg_replace('/[\x00-\x1F\x7F\x{202A}-\x{202E}\x{2066}-\x{2069}\\\\\/]/u', '_', mb_scrub($file->getClientOriginalName(), 'UTF-8')), 0, 170);
                $row = (new StudentReport)->forceFill(['tenant_id' => $tenant->id, 'student_profile_id' => $student->id, 'title' => $r->validated('title'), 'reported_on' => $r->validated('reported_on'), 'path' => $path, 'original_name' => $name, 'mime' => $file->getMimeType(), 'size' => $size, 'uploaded_by_user_id' => $actor instanceof User ? $actor->id : null, 'uploaded_by_admin_id' => $actor instanceof PlatformAdmin ? $actor->id : null]);
                $row->save();
                $this->audit($actor, $tenant, $row, 'reports.upload');
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }throw $e;
        }

        return back(303);
    }

    public function download(Request $r)
    {
        $row = $this->audience($r)->whereKey($r->route('reportId'))->firstOrFail();
        Gate::authorize('view', $row);
        $path = $row->path;
        abort_unless(preg_match('#\Atenants/'.$this->tenant($r)->id.'/reports/[a-zA-Z0-9]+\.(pdf|jpg|jpeg|png|webp)\z#', $path) && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, $row->original_name, ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow']);
    }

    public function archive(Request $r)
    {
        $r->validate(['confirmed' => ['accepted'], 'restore' => ['required', 'boolean']]);
        DB::transaction(function () use ($r) {
            [$t,$actor] = $this->locked($r);
            $row = $this->audience($r)->whereKey($r->route('reportId'))->firstOrFail();
            abort_unless(InstructorAccess::permits($actor, $row), 404);
            $r->boolean('restore') ? $row->restore() : $row->delete();
            $this->audit($actor, $t, $row, 'reports.lifecycle');
        });

        return back(303);
    }

    /** Owner-requested permanent deletion: removes the report and its private file and frees quota. */
    public function destroy(Request $r)
    {
        $r->validate(['confirmed' => ['required', 'accepted']]);
        $path = null;
        DB::transaction(function () use ($r, &$path) {
            [$t,$actor] = $this->locked($r);
            $row = $this->audience($r)->whereKey($r->route('reportId'))->firstOrFail();
            abort_unless(InstructorAccess::permits($actor, $row), 404);
            $path = $row->path;
            $this->audit($actor, $t, $row, 'reports.delete');
            $row->forceDelete();
        });
        // Delete the stored file only after commit, and only inside this workspace's report folder.
        if ($path && preg_match('#\Atenants/'.$this->tenant($r)->id.'/reports/[a-zA-Z0-9]+\.(pdf|jpg|jpeg|png|webp)\z#', $path)) {
            Storage::disk('local')->delete($path);
        }

        return back(303);
    }

    private function audit($actor, $tenant, $row, $action)
    {
        (new ActivityLog)->forceFill(['tenant_id' => $tenant->id, 'action' => $action, 'subject_type' => 'student_report', 'subject_id' => $row->id, 'occurred_at' => now(), $actor instanceof PlatformAdmin ? 'actor_admin_id' : 'actor_user_id' => $actor->id])->save();
    }
}
