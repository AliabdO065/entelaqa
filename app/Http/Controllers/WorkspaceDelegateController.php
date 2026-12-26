<?php

namespace App\Http\Controllers;

use App\Actions\ManageWorkspaceDelegate;
use App\Http\Requests\WorkspaceDelegateRequest;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\User;
use App\Support\DirectorySearch;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class WorkspaceDelegateController
{
    /** Platform-wide manager directory: every additional manager across workspaces, paginated. */
    public function page(Request $request)
    {
        abort_unless($request->user() instanceof PlatformAdmin, 403);
        Gate::authorize('create', Tenant::class);
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'in:active,suspended'], 'workspace' => ['nullable', 'integer', 'exists:tenants,id'],
            'workspace_search' => ['nullable', 'string', 'max:100'], 'workspace_page' => ['nullable', 'integer', 'min:1', 'max:1000000'], 'page' => ['nullable', 'integer', 'min:1']]);
        $query = User::query()->where('workspace_delegate', true)->where('role', 'owner')
            ->with(['tenant' => fn ($t) => $t->withTrashed()->select(['id', 'name_ar', 'name_en', 'slug', 'deleted_at'])]);
        if ($workspace = $filters['workspace'] ?? null) {
            $query->where('tenant_id', $workspace);
        }
        if ($status = $filters['status'] ?? null) {
            $query->where('status', $status);
        }
        if ($search = $filters['search'] ?? null) {
            $query->where(fn ($q) => DirectorySearch::text($q, $search));
        }
        $selected = ! empty($filters['workspace']) ? Tenant::withTrashed()->find($filters['workspace']) : null;
        $choices = Tenant::query()->select(['id', 'name_ar', 'name_en']);
        if ($term = $filters['workspace_search'] ?? null) {
            $choices->where(fn ($q) => DirectorySearch::text($q, $term, ['name_ar', 'name_en'], ['slug'])->orWhereHas('owner', fn ($u) => DirectorySearch::text($u, $term, ['name_ar', 'name_en'], [])));
        }
        $workspacePage = $choices->orderBy('id')->paginate(20, ['*'], 'workspace_page')->withQueryString()
            ->through(fn ($t) => ['id' => $t->id, 'name' => ['ar' => $t->name_ar, 'en' => $t->name_en]]);
        $workspaces = collect($workspacePage->items());
        if ($selected && ! $workspaces->contains('id', $selected->id)) {
            $workspaces->prepend(['id' => $selected->id, 'name' => ['ar' => $selected->name_ar, 'en' => $selected->name_en]]);
        }

        return Inertia::render('WorkspaceManagers', [
            'members' => $query->orderBy('tenant_id')->orderBy('id')->paginate(20)->withQueryString()->through(fn (User $u) => [
                'id' => $u->id, 'name_ar' => $u->name_ar, 'name_en' => $u->name_en, 'mobile' => $u->mobile, 'username' => $u->username,
                'status' => $u->status->value, 'version' => $u->auth_version,
                'workspace' => ['id' => $u->tenant_id, 'name' => ['ar' => $u->tenant?->name_ar, 'en' => $u->tenant?->name_en], 'archived' => (bool) $u->tenant?->trashed()],
            ]),
            'workspaces' => $workspaces->values(), 'workspacePagination' => $workspacePage,
            'filters' => ['search' => $filters['search'] ?? '', 'status' => $filters['status'] ?? '', 'workspace' => $filters['workspace'] ?? null, 'workspace_search' => $filters['workspace_search'] ?? ''],
            'limit' => ManageWorkspaceDelegate::LIMIT,
            'management' => ['admin' => true, 'base' => '/admin', 'avatar_url' => null, 'name' => ['ar' => 'إدارة المنصة', 'en' => 'Platform administration']],
        ])->toResponse($request)->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function index(Request $request, Tenant $adminTenant)
    {
        abort_unless($request->user() instanceof PlatformAdmin, 403);
        Gate::authorize('inspect', $adminTenant);

        return response()->json(['members' => User::forTenant($adminTenant)->where('role', 'owner')->where('workspace_delegate', true)->orderBy('id')->get()->map(fn ($u) => ['id' => $u->id, 'name_ar' => $u->name_ar, 'name_en' => $u->name_en, 'mobile' => $u->mobile, 'username' => $u->username, 'status' => $u->status->value, 'version' => $u->auth_version])])->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function mutate(WorkspaceDelegateRequest $request, ManageWorkspaceDelegate $action, Tenant $adminTenant)
    {
        try {
            $result = $action->run($request->user(), $adminTenant, $request->route('delegateOperation', 'store'), $request->validated(), $request->route('delegateMember') ? (int) $request->route('delegateMember') : null);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['username' => __('team.duplicate')]);
        }

        return response()->json($result)->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
