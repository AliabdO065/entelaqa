<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Tenant accounts may omit a mobile; every account keeps its required per-tenant username.
        // The existing format CHECK passes for NULL, and the (tenant_id, mobile) unique key allows many NULLs.
        // Platform administrators stay mobile-only and are not changed.
        DB::statement('ALTER TABLE users MODIFY mobile VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NULL');
    }

    public function down(): void
    {
        if (DB::table('users')->whereNull('mobile')->exists()) {
            throw new RuntimeException('Accounts without a mobile prevent rollback.');
        }
        DB::statement('ALTER TABLE users MODIFY mobile VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL');
    }
};
