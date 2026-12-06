<?php

use App\Support\TenantSchema as T;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE users DROP CHECK users_role_ck, ADD CONSTRAINT users_role_ck CHECK (CAST(role AS BINARY) IN ('owner','instructor','student'))");
        Schema::table('tenants', fn (Blueprint $t) => $t->boolean('team_enabled')->default(false));
        foreach (['student_profiles', 'assessments', 'tasks'] as $table) {
            Schema::table($table, function (Blueprint $t): void {
                $t->unsignedBigInteger('assigned_teacher_user_id')->nullable();
                $t->string('assigned_teacher_user_role', 32)->nullable();
                $t->index(['tenant_id', 'assigned_teacher_user_id', 'id']);
                $t->foreign(['tenant_id', 'assigned_teacher_user_id', 'assigned_teacher_user_role'], $t->getTable().'_assigned_teacher_fk')->references(['tenant_id', 'id', 'role'])->on('users')->restrictOnDelete();
            });
            DB::statement("UPDATE `$table` r JOIN users u ON u.tenant_id=r.tenant_id AND u.role='owner' AND u.deleted_at IS NULL SET r.assigned_teacher_user_id=u.id, r.assigned_teacher_user_role='owner'");
            T::check($table, $table.'_assigned_teacher_ck', "(assigned_teacher_user_id IS NULL AND assigned_teacher_user_role IS NULL) OR (assigned_teacher_user_id IS NOT NULL AND assigned_teacher_user_role IS NOT NULL AND CAST(assigned_teacher_user_role AS BINARY) IN ('owner','instructor'))");
        }
        foreach (['groups' => 'teacher_role', 'class_sessions' => 'teacher_role', 'attendance_records' => 'marked_by_user_role', 'assessment_results' => 'graded_by_user_role', 'attendance_changes' => 'actor_user_role'] as $table => $column) {
            DB::statement("ALTER TABLE `$table` DROP CHECK `{$table}_{$column}_ck`, ADD CONSTRAINT `{$table}_{$column}_ck` CHECK (CAST(`$column` AS BINARY) IN ('owner','instructor'))");
        }
        Schema::table('learning_resources', function (Blueprint $t): void {
            $t->unsignedBigInteger('audience_teacher_user_id')->nullable();
            $t->index(['tenant_id', 'audience_teacher_user_id', 'id']);
            T::foreign($t, 'audience_teacher_user_id', 'users');
        });
    }

    public function down(): void
    {
        if (DB::table('users')->where('role', 'instructor')->exists()) {
            throw new RuntimeException('Archive is not purge: instructor accounts must be retained. Rollback refused.');
        }
        Schema::table('learning_resources', function (Blueprint $t): void {
            $t->dropForeign('learning_resources_audience_teacher_user_id_fk');
            $t->dropIndex(['tenant_id', 'audience_teacher_user_id', 'id']);
            $t->dropColumn('audience_teacher_user_id');
        });
        foreach (['student_profiles', 'assessments', 'tasks'] as $table) {
            DB::statement("ALTER TABLE `$table` DROP CHECK `{$table}_assigned_teacher_ck`");
            Schema::table($table, function (Blueprint $t): void {
                $t->dropForeign($t->getTable().'_assigned_teacher_fk');
                // MySQL may retain this implicit supporting index after its FK is
                // removed (especially on a restored CREATE TABLE schema).
                if (Schema::hasIndex($t->getTable(), $t->getTable().'_assigned_teacher_fk')) {
                    $t->dropIndex($t->getTable().'_assigned_teacher_fk');
                }
                $t->dropIndex(['tenant_id', 'assigned_teacher_user_id', 'id']);
                $t->dropColumn(['assigned_teacher_user_id', 'assigned_teacher_user_role']);
            });
        }
        foreach (['groups' => 'teacher_role', 'class_sessions' => 'teacher_role', 'attendance_records' => 'marked_by_user_role', 'assessment_results' => 'graded_by_user_role', 'attendance_changes' => 'actor_user_role'] as $table => $column) {
            DB::statement("ALTER TABLE `$table` DROP CHECK `{$table}_{$column}_ck`, ADD CONSTRAINT `{$table}_{$column}_ck` CHECK (CAST(`$column` AS BINARY) IN ('owner'))");
        }
        Schema::table('tenants', fn (Blueprint $t) => $t->dropColumn('team_enabled'));
        DB::statement("ALTER TABLE users DROP CHECK users_role_ck, ADD CONSTRAINT users_role_ck CHECK (CAST(role AS BINARY) IN ('owner','student'))");
    }
};
