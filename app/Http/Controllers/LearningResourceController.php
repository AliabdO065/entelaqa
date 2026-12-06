<?php

namespace App\Http\Controllers;

use App\Enums\AccountRole;
use App\Http\Requests\LearningResourceRequest;
use App\Models\ActivityLog;
use App\Models\LearningResource;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\LearningResourcePolicy;
use App\Support\InstructorAccess;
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
        $filters = $r->validate(['search' => ['nullable', 'string', 'max:100'], 'archived' => ['nullable', 'boolean'], 'page' => ['nullable', 'integer', 'min:1']]);
        $query = LearningResource::forTenant($tenant);
        $this->audience($query, $r);
        if ($staff && ($filters['archived'] ?? false)) {
            $query->onlyTrashed();
        }
        if ($filters['search'] ?? null) {
            $query->where('title', 'like', '%'.addcslashes($filters['search'], '%_\\').'%');
        }
        $base = $this->base($r);
        $rows = $query->latest('id')->paginate(15)->withQueryString()->through(fn ($row) => ['id' => $row->id, 'title' => $row->title, 'description' => $row->description,
            'filename' => $row->original_name, 'mime' => $row->mime, 'size' => $row->size, 'created_at' => $row->created_at->toIso8601String(), 'archived' => $row->trashed(), 'download_url' => $base.'/resources/'.$row->id.'/download']);
        $student = ! $staff && ! $r->routeIs('admin.*') ? $r->user()->studentProfile : null;

        return Inertia::render('LearningResources', ['resources' => $rows, 'filters' => $filters, 'canManage' => $staff, 'base' => $base,
            'maxUploadBytes' => $this->uploadLimit(),
            'usedBytes' => $staff ? (int) LearningResource::withTrashed()->forTenant($tenant)->sum('size') : null,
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
                if ((int) DB::table('learning_resources')->where('tenant_id', $tenant->id)->sum('size') + $file->getSize() > 209715200) {
                    throw ValidationException::withMessages(['file' => __('resources.quota')]);
                }
                $path = $file->store('tenants/'.$tenant->id.'/resources', 'local');
                abort_unless($path, 503);
                $name = mb_substr(preg_replace('/[\x00-\x1F\x7F\x{202A}-\x{202E}\x{2066}-\x{2069}\\\\\/]/u', '_', mb_scrub($file->getClientOriginalName(), 'UTF-8')), 0, 170);
                $row = (new LearningResource)->forceFill(['tenant_id' => $tenant->id, 'title' => $r->validated('title'), 'description' => $r->validated('description'),
                    'path' => $path, 'original_name' => $name, 'mime' => $file->getMimeType(), 'size' => $file->getSize(),
                    'audience_teacher_user_id' => InstructorAccess::actor()?->id,
                    'uploaded_by_user_id' => $r->user() instanceof PlatformAdmin ? null : $r->user()->id, 'uploaded_by_admin_id' => $r->user() instanceof PlatformAdmin ? $r->user()->id : null]);
                $row->save();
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

    private function uploadLimit(): int
    {
        $bytes = static function (string $value): int {
            $value = trim($value);

            return (int) ((float) $value * match (strtoupper(substr($value, -1))) {
                'G' => 1073741824, 'M' => 1048576, 'K' => 1024, default => 1
            });
        };
        $post = $bytes(ini_get('post_max_size'));

        return max(0, min(5242880, $bytes(ini_get('upload_max_filesize')), $post > 0 ? max(0, $post - 65536) : 5242880));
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
            $teacher = $r->user()->studentProfile?->assigned_teacher_user_id;
            $query->where(fn ($q) => $q->whereNull('audience_teacher_user_id')->orWhere('audience_teacher_user_id', $teacher));
        }
    }
}
