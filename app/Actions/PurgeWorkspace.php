<?php

namespace App\Actions;

use App\Models\PlatformAdmin;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Owner-requested permanent deletion of an archived workspace (2026-12-26).
 *
 * Only a platform administrator, only from the archive, and only after re-entering their own password and the
 * workspace link. Every row of the workspace (all tables carry a non-null tenant_id and cross-table keys are
 * tenant-composite, so no other workspace can reference them) and its private files are removed. A platform
 * activity entry records the action without personal data.
 */
final class PurgeWorkspace
{
    public function run(PlatformAdmin $operator, Tenant $tenant, string $password, string $slug): void
    {
        $directories = [];
        DB::transaction(function () use ($operator, $tenant, $password, $slug, &$directories): void {
            $actor = PlatformAdmin::whereKey($operator->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->auth_version === $operator->auth_version, 403);
            $target = Tenant::withTrashed()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('lifecycle', $target);
            if (! $target->trashed()) {
                throw ValidationException::withMessages(['action' => __('workspace.purge_archived')]);
            }
            if (! Hash::check($password, $actor->password)) {
                throw ValidationException::withMessages(['current_password' => __('identity.current_password')]);
            }
            if (! hash_equals($target->slug, strtolower(trim($slug)))) {
                throw ValidationException::withMessages(['confirm_slug' => __('workspace.purge_slug')]);
            }
            $tables = collect(DB::select("SELECT DISTINCT TABLE_NAME AS name FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'tenant_id' AND TABLE_NAME <> 'tenants'"))->pluck('name');
            DB::statement('SET FOREIGN_KEY_CHECKS = 0');
            try {
                foreach ($tables as $table) {
                    DB::table($table)->where('tenant_id', $target->id)->delete();
                }
                DB::table('tenants')->where('id', $target->id)->delete();
            } finally {
                DB::statement('SET FOREIGN_KEY_CHECKS = 1');
            }
            DB::table('platform_activity_logs')->insert(['actor_admin_id' => $actor->id, 'action' => 'workspace.purge', 'subject_type' => 'tenant', 'subject_id' => $target->id,
                'metadata' => json_encode(['slug' => $target->slug]), 'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            $id = $target->id;
            $directories = ["tenant-avatars/$id", "student-photos/$id", "portfolio/$id", "tenants/$id"];
        });
        foreach ($directories as $directory) {
            Storage::disk('local')->deleteDirectory($directory);
        }
    }
}
