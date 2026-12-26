<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\User;
use App\Support\DirectorySearch;
use App\Support\StudyTools;
use App\Support\WorkspaceModules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Platform-only permissions page (owner request, 2026-12-26): every module, team, community and study tool
 * a workspace may use is granted here, separately from the workspace edit form. Owners cannot change it.
 */
class WorkspacePermissionController
{
    public function index(Request $request)
    {
        abort_unless($request->user() instanceof PlatformAdmin, 403);
        Gate::authorize('create', Tenant::class);
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']]);
        $query = Tenant::query()->with('owner')->orderBy('name_ar');
        if ($search = $filters['search'] ?? null) {
            $query->where(fn ($q) => DirectorySearch::text($q, $search, ['name_ar', 'name_en'], ['slug'])->orWhereHas('owner', fn ($u) => DirectorySearch::text($u, $search)));
        }

        return Inertia::render('WorkspacePermissions', [
            'workspaces' => $query->paginate(10)->withQueryString()->through(fn (Tenant $t) => [
                'id' => $t->id, 'name' => ['ar' => $t->name_ar, 'en' => $t->name_en], 'slug' => $t->slug,
                'owner' => $t->owner ? ['ar' => $t->owner->name_ar, 'en' => $t->owner->name_en] : null,
                'modules' => WorkspaceModules::enabled($t), 'team_enabled' => (bool) $t->team_enabled,
                'community_enabled' => (bool) $t->community_enabled, 'study_tools' => StudyTools::enabled($t),
            ]),
            'filters' => ['search' => $filters['search'] ?? ''],
            'catalog' => ['modules' => WorkspaceModules::MODULES, 'study' => StudyTools::TOOLS],
            'management' => ['admin' => true, 'base' => '/admin', 'avatar_url' => null, 'name' => ['ar' => 'إدارة المنصة', 'en' => 'Platform administration']],
        ]);
    }

    public function update(Request $request, Tenant $adminTenant)
    {
        abort_unless($request->user() instanceof PlatformAdmin, 403);
        Gate::authorize('update', $adminTenant);
        $data = $request->validate([
            'modules' => ['present', 'array', 'max:'.count(WorkspaceModules::MODULES)], 'modules.*' => ['string', 'distinct', Rule::in(WorkspaceModules::MODULES)],
            'study_tools' => ['present', 'array', 'max:'.count(StudyTools::TOOLS)], 'study_tools.*' => ['string', 'distinct', Rule::in(StudyTools::TOOLS)],
            'team_enabled' => ['required', 'boolean'], 'community_enabled' => ['required', 'boolean'],
        ]);
        DB::transaction(function () use ($request, $adminTenant, $data): void {
            $tenant = Tenant::whereKey($adminTenant->id)->lockForUpdate()->firstOrFail();
            $actor = PlatformAdmin::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('update', $tenant);
            if ((bool) $tenant->team_enabled !== (bool) $data['team_enabled']) {
                // Turning the team on or off ends assistant sessions, as on the workspace form.
                User::withTrashed()->where('tenant_id', $tenant->id)->where('role', 'instructor')->increment('auth_version');
            }
            $tenant->forceFill(['modules' => WorkspaceModules::normalize($data['modules']), 'study_tools' => StudyTools::normalize($data['study_tools']),
                'team_enabled' => (bool) $data['team_enabled'], 'community_enabled' => (bool) $data['community_enabled']])->save();
            (new ActivityLog)->forceFill(['tenant_id' => $tenant->id, 'actor_admin_id' => $actor->id, 'action' => 'workspace.permissions',
                'subject_type' => 'tenant', 'subject_id' => $tenant->id, 'occurred_at' => now()])->save();
        });

        return back(303)->with('success', __('workspace.permissions_saved'));
    }
}
