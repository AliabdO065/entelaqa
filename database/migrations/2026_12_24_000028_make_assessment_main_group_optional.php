<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // The main group becomes optional; recipients still come from assigned groups/students.
        // The composite (tenant_id, group_id) foreign key is kept and is only checked when a group is set.
        DB::statement('ALTER TABLE assessments MODIFY group_id BIGINT UNSIGNED NULL');
    }

    public function down(): void
    {
        if (DB::table('assessments')->whereNull('group_id')->exists()) {
            throw new RuntimeException('Assessments without a main group prevent rollback.');
        }
        // MySQL refuses to tighten a column used by a foreign key, so restore it around the change.
        DB::statement('ALTER TABLE assessments DROP FOREIGN KEY assessments_group_id_fk');
        DB::statement('ALTER TABLE assessments MODIFY group_id BIGINT UNSIGNED NOT NULL');
        DB::statement('ALTER TABLE assessments ADD CONSTRAINT assessments_group_id_fk FOREIGN KEY (tenant_id, group_id) REFERENCES `groups` (tenant_id, id) ON DELETE RESTRICT');
    }
};
