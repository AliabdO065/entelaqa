<?php

use App\Support\TenantSchema as T;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner request: a teacher (assistant or main) can share a file with one group or with chosen students,
 * while management keeps supervision of every file. Additive: existing files keep their current audience.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_resources', function (Blueprint $t): void {
            $t->unsignedBigInteger('audience_group_id')->nullable();
            $t->index(['tenant_id', 'audience_group_id', 'id']);
            T::foreign($t, 'audience_group_id', 'groups');
        });
        T::create('learning_resource_students', function (Blueprint $t): void {
            $t->unsignedBigInteger('learning_resource_id');
            $t->unsignedBigInteger('student_profile_id');
            $t->unique(['tenant_id', 'learning_resource_id', 'student_profile_id'], 'learning_resource_students_uq');
            $t->index(['tenant_id', 'student_profile_id', 'learning_resource_id'], 'learning_resource_students_student_ix');
            // Permanent file deletion removes its recipient rows with it.
            T::foreign($t, 'learning_resource_id', 'learning_resources', 'cascade');
            T::foreign($t, 'student_profile_id', 'student_profiles');
        });
    }

    public function down(): void
    {
        if (DB::table('learning_resource_students')->exists() || DB::table('learning_resources')->whereNotNull('audience_group_id')->exists()) {
            throw new RuntimeException('Files are shared with groups or students. Rollback refused to avoid widening their audience.');
        }
        Schema::dropIfExists('learning_resource_students');
        Schema::table('learning_resources', function (Blueprint $t): void {
            $t->dropForeign('learning_resources_audience_group_id_fk');
            $t->dropIndex(['tenant_id', 'audience_group_id', 'id']);
            $t->dropColumn('audience_group_id');
        });
    }
};
