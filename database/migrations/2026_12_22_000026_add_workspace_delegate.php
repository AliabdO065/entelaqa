<?php

use App\Support\TenantSchema as T;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Keep one canonical owner. Additional owner-role credentials are explicitly delegated.
        DB::statement("ALTER TABLE users ADD workspace_delegate BOOLEAN NOT NULL DEFAULT false, MODIFY owner_tenant_key BIGINT UNSIGNED GENERATED ALWAYS AS (CASE WHEN role = 'owner' AND workspace_delegate = 0 AND deleted_at IS NULL THEN tenant_id ELSE NULL END) STORED, ADD delegate_tenant_key BIGINT UNSIGNED GENERATED ALWAYS AS (CASE WHEN workspace_delegate = 1 AND deleted_at IS NULL THEN tenant_id ELSE NULL END) STORED, ADD UNIQUE KEY users_delegate_tenant_unique (delegate_tenant_key)");
        T::check('users', 'users_delegate_owner_ck', "workspace_delegate IN (0,1) AND (workspace_delegate = 0 OR CAST(role AS BINARY) = 'owner')");
    }

    public function down(): void
    {
        if (DB::table('users')->where('workspace_delegate', true)->exists()) {
            throw new RuntimeException('Retained delegated accounts prevent rollback.');
        }
        T::statement('ALTER TABLE users DROP CHECK users_delegate_owner_ck');
        DB::statement("ALTER TABLE users DROP INDEX users_delegate_tenant_unique, DROP COLUMN delegate_tenant_key, MODIFY owner_tenant_key BIGINT UNSIGNED GENERATED ALWAYS AS (CASE WHEN role = 'owner' AND deleted_at IS NULL THEN tenant_id ELSE NULL END) STORED, DROP COLUMN workspace_delegate");
    }
};
