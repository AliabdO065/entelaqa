<?php

namespace App\Http\Controllers;

use App\Actions\ManageWorkspaceDelegate;
use App\Http\Requests\WorkspaceDelegateRequest;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class WorkspaceDelegateController
{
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
