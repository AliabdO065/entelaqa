<?php

namespace App\Http\Controllers;

use App\Enums\AccountRole;
use App\Http\Requests\LearningResourceRequest;
use App\Models\ActivityLog;
use App\Models\Group;
use App\Models\LearningResource;
use App\Models\PlatformAdmin;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\LearningResourcePolicy;
use App\Support\InstructorAccess;
use App\Support\PrivateUploadLimit;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class LearningResourceController
{
    private function tenant(Request $r): Tenant
    {
        return $r->route('adminTenant') ?? app(TenantContext::class)->get();
    }

    private function base(Request $r): string
    {
        return $r->routeIs('admin.*') ? '/admin/tenants/'.$this->tenant($r)->id : '/'.$this->tenant($r)->slug;
    }

    public function index(Request $r)
    {
        $tenant = $this->tenant($r);
        Gate::authorize('read', [LearningResourcePolicy::class, $tenant]);
        $staff = Gate::allows('manage', [LearningResourcePolicy::class, $tenant]);
        $filters = $r->validate(['search' => ['nullable', 'string', 'max:100'], 'archived' => ['nullable', 'boolean'], 'teacher' => ['nullable', 'regex:/\A(all|[1-9][0-9]{0,18})\z/'], 'page' => ['nullable', 'integer', 'min:1']]);
        $query = LearningResource::forTenant($tenant);
        $this->audience($query, $r);
        if ($staff && ($filters['archived'] ?? false)) {
            $query->onlyTrashed();
        }
        $supervisor = $staff && ! InstructorAccess::actor();
        if ($supervisor && ($filters['teacher'] ?? null)) {
            $filters['teacher'] === 'all' ? $query->whereNull('audience_teacher_user_id') : $query->where('audience_teacher_user_id', (int) $filters['teacher']);
        }
        if ($filters['search'] ?? null) {
            $query->where('title', 'like', '%'.addcslashes($filters['search'], '%_\\').'%');
        }
        $base = $this->base($r);
        $names = $supervisor ? User::withTrashed()->forTenant($tenant)->whereIn('role', ['owner', 'instructor'])->get(['id', 'name_ar', 'name_en'])->keyBy('id') : collect();
        if ($staff) {
            $query->with(['audienceGroup' => fn ($q) => $q->withTrashed()])->withCount('recipients');
        }
        $rows = $query->latest('id')->paginate(15)->withQueryString()->through(fn ($row) => ['id' => $row->id, 'title' => $row->title, 'description' => $row->description,
            'filename' => $row->original_name, 'mime' => $row->mime, 'size' => $row->size, 'created_at' => $row->created_at->toIso8601String(), 'archived' => $row->trashed(),
            'audience' => $staff ? $this->audienceLabel($row, $names) : null, 'download_url' => $base.'/resources/'.$row->id.'/download']);
        $student = ! $staff && ! $r->routeIs('admin.*') ? $r->user()->studentProfile : null;

        return Inertia::render('LearningResources', ['resources' => $rows, 'filters' => $filters, 'canManage' => $staff, 'base' => $base,
            'maxUploadBytes' => $this->uploadLimit(),
            // Supervision: management chooses each upload's audience and can filter by teacher.
            'teachers' => $supervisor ? User::forTenant($tenant)->whereIn('role', ['owner', 'instructor'])->where('status', 'active')->orderBy('id')->limit(100)->get(['id', 'name_ar', 'name_en'])->map(fn ($u) => ['id' => $u->id, 'name' => ['ar' => $u->name_ar, 'en' => $u->name_en]]) : [],
            'selfId' => $supervisor && $r->user() instanceof User ? $r->user()->id : null,
            // Groups and students a file can be shared with (an assistant only sees their own).
            'shareGroups' => $staff ? Group::forTenant($tenant)->where('status', 'active')->orderBy('name_ar')->limit(200)->get(['id', 'name_ar', 'name_en'])->map(fn ($g) => ['id' => $g->id, 'name' => ['ar' => $g->name_ar, 'en' => $g->name_en]]) : [],
            'shareStudents' => $staff ? StudentProfile::forTenant($tenant)->whereHas('user', fn ($q) => $q->whereNull('deleted_at'))->with('user:id,name_ar,name_en')->orderBy('id')->limit(500)->get()->map(fn ($p) => ['id' => $p->id, 'name' => ['ar' => $p->user->name_ar, 'en' => $p->user->name_en]]) : [],
            'quotaBytes' => PrivateUploadLimit::quota(), 'usedBytes' => $staff ? (int) (DB::table('learning_resources')->where('tenant_id', $tenant->id)->sum('size') + DB::table('student_reports')->where('tenant_id', $tenant->id)->sum('size')) : null,
            'management' => ['admin' => $r->routeIs('admin.*'), 'base' => $r->routeIs('admin.*') ? '/admin' : $base,
                'student_base' => $student ? '/'.$tenant->slug.'/'.$student->slug : null, 'name' => ['ar' => $tenant->name_ar, 'en' => $tenant->name_en]]]);
    }

    public function store(LearningResourceRequest $r)
    {
        $path = null;
        try {
            DB::transaction(function () use ($r, &$path) {
                $tenant = $this->locked($r);
                $file = $r->file('file');
                $audience = $this->audienceFor($r, $tenant);
                if ((int) DB::table('learning_resources')->where('tenant_id', $tenant->id)->sum('size') + DB::table('student_reports')->where('tenant_id', $tenant->id)->sum('size') + $file->getSize() > PrivateUploadLimit::quota()) {
                    throw ValidationException::withMessages(['file' => __('resources.quota')]);
                }
                $path = $file->store('tenants/'.$tenant->id.'/resources', 'local');
                abort_unless($path, 503);
                $name = mb_substr(preg_replace('/[\x00-\x1F\x7F\x{202A}-\x{202E}\x{2066}-\x{2069}\\\\\/]/u', '_', mb_scrub($file->getClientOriginalName(), 'UTF-8')), 0, 170);
                $row = (new LearningResource)->forceFill(['tenant_id' => $tenant->id, 'title' => $r->validated('title'), 'description' => $r->validated('description'),
                    'path' => $path, 'original_name' => $name, 'mime' => $file->getMimeType(), 'size' => $file->getSize(),
                    'audience_teacher_user_id' => $audience['teacher'], 'audience_group_id' => $audience['group'],
                    'uploaded_by_user_id' => $r->user() instanceof PlatformAdmin ? null : $r->user()->id, 'uploaded_by_admin_id' => $r->user() instanceof PlatformAdmin ? $r->user()->id : null]);
                $row->save();
                foreach ($audience['students'] as $student) {
                    DB::table('learning_resource_students')->insert(['tenant_id' => $tenant->id, 'learning_resource_id' => $row->id, 'student_profile_id' => $student, 'created_at' => now(), 'updated_at' => now()]);
                }
                $this->audit($r, $tenant, $row, 'resources.upload');
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }

        return back(303);
    }

    /**
     * Who a new file is for. Optional narrowing: one group (its current students) or chosen students.
     * Instructors always keep themselves as the file's teacher and may only pick their own groups/students;
     * management picks a teacher's students, the whole workspace, a group or students. Management sees every file.
     *
     * @return array{teacher: ?int, group: ?int, students: list<int>}
     */
    private function audienceFor(Request $r, Tenant $tenant): array
    {
        $instructor = InstructorAccess::actor();
        $teacher = $instructor?->id;
        if (! $instructor && $r->filled('audience_teacher_user_id')) {
            $teacher = User::forTenant($tenant)->whereIn('role', ['owner', 'instructor'])->where('status', 'active')->whereKey((int) $r->input('audience_teacher_user_id'))->value('id');
            if (! $teacher) {
                throw ValidationException::withMessages(['audience_teacher_user_id' => __('resources.invalid')]);
            }
        }
        $group = null;
        if ($r->filled('audience_group_id')) {
            // forTenant applies the instructor scope, so an assistant can only reach their own groups.
            $group = Group::forTenant($tenant)->where('status', 'active')->whereKey((int) $r->input('audience_group_id'))->first(['id', 'teacher_id']);
            if (! $group) {
                throw ValidationException::withMessages(['audience_group_id' => __('resources.invalid')]);
            }
            // The group's own teacher keeps seeing the file in their library.
            $teacher = $instructor?->id ?? $group->teacher_id;
        }
        $students = array_values(array_unique(array_map('intval', (array) $r->input('student_ids', []))));
        if ($students && StudentProfile::forTenant($tenant)->whereKey($students)->count() !== count($students)) {
            throw ValidationException::withMessages(['student_ids' => __('resources.invalid')]);
        }

        return ['teacher' => $teacher, 'group' => $group?->id, 'students' => $students];
    }

    /** Audience shown to staff: a group, chosen students, one teacher's students or the whole workspace. */
    private function audienceLabel(LearningResource $row, $names): array
    {
        if ($row->audience_group_id) {
            return ['type' => 'group', 'name' => ['ar' => $row->audienceGroup?->name_ar, 'en' => $row->audienceGroup?->name_en], 'count' => null];
        }
        if ($row->recipients_count) {
            return ['type' => 'students', 'name' => null, 'count' => $row->recipients_count];
        }
        if ($row->audience_teacher_user_id) {
            $user = $names->get($row->audience_teacher_user_id);

            return ['type' => 'teacher', 'name' => $user ? ['ar' => $user->name_ar, 'en' => $user->name_en] : null, 'count' => null];
        }

        return ['type' => 'all', 'name' => null, 'count' => null];
    }

    private function uploadLimit(): int
    {
        return PrivateUploadLimit::bytes();
    }

    private function locked(Request $r): Tenant
    {
        $tenant = Tenant::withTrashed()->whereKey($this->tenant($r)->id)->lockForUpdate()->firstOrFail();
        $actor = $r->user() instanceof PlatformAdmin ? PlatformAdmin::whereKey($r->user()->id)->lockForUpdate()->first() : $r->user()->fresh();
        abort_unless($actor && $actor->auth_version === $r->user()->auth_version, 403);
        Gate::forUser($actor)->authorize('manage', [LearningResourcePolicy::class, $tenant]);

        return $tenant;
    }

    public function archive(Request $r)
    {
        $resourceId = $r->route('resourceId');
        $r->validate(['confirmed' => ['required', 'accepted'], 'restore' => ['required', 'boolean']]);
        DB::transaction(function () use ($r, $resourceId) {
            $tenant = $this->locked($r);
            $row = LearningResource::withTrashed()->forTenant($tenant)->whereKey($resourceId)->firstOrFail();
            $r->boolean('restore') ? $row->restore() : $row->delete();
            $this->audit($r, $tenant, $row, $r->boolean('restore') ? 'resources.restore' : 'resources.archive');
        });

        return back(303);
    }

    /** Owner-requested permanent deletion: removes the record and its private file and frees quota. */
    public function destroy(Request $r)
    {
        $r->validate(['confirmed' => ['required', 'accepted']]);
        $path = null;
        DB::transaction(function () use ($r, &$path) {
            $tenant = $this->locked($r);
            $row = LearningResource::withTrashed()->forTenant($tenant)->whereKey($r->route('resourceId'))->firstOrFail();
            $path = $row->path;
            $this->audit($r, $tenant, $row, 'resources.delete');
            $row->forceDelete();
        });
        // Delete the stored file only after commit, and only inside this workspace's resource folder.
        if ($path && preg_match('#\Atenants/'.$this->tenant($r)->id.'/resources/[a-zA-Z0-9]+\.(pdf|jpg|jpeg|png|webp)\z#', $path)) {
            Storage::disk('local')->delete($path);
        }

        return back(303);
    }

    public function download(Request $r)
    {
        $resourceId = $r->route('resourceId');
        $tenant = $this->tenant($r);
        Gate::authorize('read', [LearningResourcePolicy::class, $tenant]);
        $query = LearningResource::forTenant($tenant)->whereKey($resourceId);
        $this->audience($query, $r);
        $row = $query->firstOrFail();
        abort_unless(preg_match('#\Atenants/'.$tenant->id.'/resources/[a-zA-Z0-9]+\.(pdf|jpg|jpeg|png|webp)\z#', $row->path), 404);
        abort_unless(Storage::disk('local')->exists($row->path), 404);

        return Storage::disk('local')->download($row->path, $row->original_name, ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow']);
    }

    private function audit(Request $r, Tenant $tenant, LearningResource $row, string $action): void
    {
        (new ActivityLog)->forceFill(['tenant_id' => $tenant->id, 'action' => $action, 'subject_type' => 'learning_resource', 'subject_id' => $row->id,
            'occurred_at' => now(), 'actor_user_id' => $r->user() instanceof PlatformAdmin ? null : $r->user()->id, 'actor_admin_id' => $r->user() instanceof PlatformAdmin ? $r->user()->id : null])->save();
    }

    private function audience($query, Request $r): void
    {
        if ($r->user() instanceof User && $r->user()->role === AccountRole::Student) {
            $profile = $r->user()->studentProfile;
            $teacher = $profile?->assigned_teacher_user_id;
            $id = $profile?->id ?? 0;
            $recipients = fn ($q) => $q->selectRaw('1')->from('learning_resource_students as lrs')->whereColumn('lrs.learning_resource_id', 'learning_resources.id');
            $query->where(fn ($q) => $q
                // Shared with a group: its current members only.
                ->where(fn ($w) => $w->whereNotNull('audience_group_id')->whereExists(fn ($e) => $e->selectRaw('1')->from('enrollments')->whereColumn('enrollments.group_id', 'learning_resources.audience_group_id')
                    ->whereColumn('enrollments.tenant_id', 'learning_resources.tenant_id')->where('enrollments.student_profile_id', $id)->whereNull('enrollments.left_at')))
                // Shared with chosen students.
                ->orWhere(fn ($w) => $w->whereNull('audience_group_id')->whereExists(fn ($e) => $recipients($e)->where('lrs.student_profile_id', $id)))
                // Otherwise: one teacher's students, or the whole workspace.
                ->orWhere(fn ($w) => $w->whereNull('audience_group_id')->whereNotExists($recipients)
                    ->where(fn ($x) => $x->whereNull('audience_teacher_user_id')->orWhere('audience_teacher_user_id', $teacher))));
        }
    }
}
