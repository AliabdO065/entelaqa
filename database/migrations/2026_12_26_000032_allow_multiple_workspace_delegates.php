<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // The owner requested any number of platform-managed managers per workspace (2026-12-26).
        // Only the one-delegate uniqueness is removed; the canonical owner key, role CHECK and data are untouched.
        DB::statement('ALTER TABLE users DROP INDEX users_delegate_tenant_unique, DROP COLUMN delegate_tenant_key');
        DB::statement('ALTER TABLE users ADD INDEX users_delegate_list_ix (workspace_delegate, tenant_id, id)');
    }

    public function down(): void
    {
        $crowded = DB::table('users')->select('tenant_id')->where('workspace_delegate', true)->whereNull('deleted_at')
            ->groupBy('tenant_id')->havingRaw('COUNT(*) > 1')->exists();
        if ($crowded) {
            throw new RuntimeException('Workspaces with several managers prevent rollback.');
        }
        DB::statement('ALTER TABLE users DROP INDEX users_delegate_list_ix');
        DB::statement('ALTER TABLE users ADD delegate_tenant_key BIGINT UNSIGNED GENERATED ALWAYS AS (CASE WHEN workspace_delegate = 1 AND deleted_at IS NULL THEN tenant_id ELSE NULL END) STORED, ADD UNIQUE KEY users_delegate_tenant_unique (delegate_tenant_key)');
    }
};
