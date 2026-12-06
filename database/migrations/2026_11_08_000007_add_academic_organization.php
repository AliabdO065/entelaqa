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
        foreach (['tenants', 'student_profiles', 'tenant_slugs', 'student_slugs'] as $name) {
            if (DB::table($name)->where('slug', 'academics')->exists()) {
                throw new RuntimeException('The newly reserved academics path is already issued. Resolve its route reservation before upgrading.');
            }
            T::check($name, $name.'_academic_reserved_ck', "slug <> 'academics'");
        }
        Schema::table('groups', function (Blueprint $t): void {
            $t->unsignedBigInteger('teacher_id')->nullable();
            T::owner($t, 'teacher_id');
            $t->unsignedSmallInteger('capacity')->nullable();
        });
        DB::statement("UPDATE `groups` g JOIN users u ON u.tenant_id = g.tenant_id AND u.role = 'owner' AND u.deleted_at IS NULL SET g.teacher_id = u.id");
        T::check('groups', 'groups_capacity_ck', 'capacity IS NULL OR capacity BETWEEN 1 AND 1000');
        T::values('groups', 'teacher_role', ['owner']);
        T::create('group_schedules', function (Blueprint $t): void {
            $t->unsignedBigInteger('group_id');
            $t->unsignedTinyInteger('weekday');
            $t->time('local_start');
            $t->time('local_end');
            $t->date('effective_from');
            $t->date('effective_until');
            $t->string('timezone', 64)->default('Africa/Cairo');
            $t->string('location')->nullable();
            $t->string('topic_ar', 255);
            $t->string('topic_en', 255);
            $t->softDeletes();
            T::foreign($t, 'group_id', 'groups');
            $t->unique(['tenant_id', 'group_id', 'id'], 'schedule_group_identity_uq');
            $t->index(['tenant_id', 'weekday', 'effective_from', 'effective_until'], 'schedule_window_ix');
        });
        T::check('group_schedules', 'schedule_dates_ck', 'effective_until >= effective_from AND weekday BETWEEN 1 AND 7 AND local_end > local_start');
        Schema::table('class_sessions', function (Blueprint $t): void {
            $t->unsignedBigInteger('group_schedule_id')->nullable();
            $t->date('occurrence_date')->nullable();
            $t->string('timezone', 64)->default('Africa/Cairo');
            $t->unsignedBigInteger('teacher_id')->nullable();
            T::owner($t, 'teacher_id');
            $t->foreign(['tenant_id', 'group_id', 'group_schedule_id'], 'session_group_schedule_fk')->references(['tenant_id', 'group_id', 'id'])->on('group_schedules')->restrictOnDelete();
            $t->unique(['tenant_id', 'group_schedule_id', 'occurrence_date'], 'session_occurrence_uq');
            $t->index(['tenant_id', 'teacher_id', 'starts_at'], 'session_teacher_time_ix');
        });
        DB::statement('UPDATE class_sessions s JOIN `groups` g ON g.tenant_id = s.tenant_id AND g.id = s.group_id JOIN tenants t ON t.id = s.tenant_id SET s.teacher_id = g.teacher_id, s.timezone = t.timezone');
        T::values('class_sessions', 'teacher_role', ['owner']);
        T::check('class_sessions', 'session_occurrence_shape_ck', '(group_schedule_id IS NULL AND occurrence_date IS NULL) OR (group_schedule_id IS NOT NULL AND occurrence_date IS NOT NULL)');
        Schema::table('session_roster_entries', fn (Blueprint $t) => $t->timestamp('withdrawn_at')->nullable());
    }

    public function down(): void
    {
        foreach (['tenants', 'student_profiles', 'tenant_slugs', 'student_slugs'] as $name) {
            DB::statement("ALTER TABLE `$name` DROP CHECK `{$name}_academic_reserved_ck`");
        }
        Schema::table('session_roster_entries', fn (Blueprint $t) => $t->dropColumn('withdrawn_at'));
        Schema::table('class_sessions', function (Blueprint $t): void {
            $t->dropForeign('session_group_schedule_fk');
            $t->dropForeign('class_sessions_teacher_id_fk');
            $t->dropUnique('session_occurrence_uq');
            $t->dropIndex('session_teacher_time_ix');
        });
        DB::statement('ALTER TABLE class_sessions DROP CHECK session_occurrence_shape_ck, DROP CHECK class_sessions_teacher_role_ck');
        Schema::table('class_sessions', fn (Blueprint $t) => $t->dropColumn(['group_schedule_id', 'occurrence_date', 'timezone', 'teacher_id', 'teacher_role']));
        Schema::dropIfExists('group_schedules');
        Schema::table('groups', fn (Blueprint $t) => $t->dropForeign('groups_teacher_id_fk'));
        DB::statement('ALTER TABLE `groups` DROP CHECK groups_capacity_ck, DROP CHECK groups_teacher_role_ck');
        Schema::table('groups', fn (Blueprint $t) => $t->dropColumn(['teacher_id', 'teacher_role', 'capacity']));
    }
};
