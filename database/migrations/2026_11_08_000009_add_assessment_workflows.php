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
        Schema::table('assessments', function (Blueprint $t): void {
            $t->unsignedSmallInteger('allowed_attempts')->default(1);
            $t->unsignedInteger('edit_revision')->default(1);
        });
        T::check('assessments', 'assessment_attempt_limit_ck', 'allowed_attempts BETWEEN 1 AND 10');
        DB::statement('ALTER TABLE assessment_attempts DROP CHECK attempts_number_ck');
        T::check('assessment_attempts', 'attempts_number_ck', 'attempt_number BETWEEN 1 AND 10');
        Schema::table('assessment_attempts', function (Blueprint $t): void {
            $t->unsignedInteger('save_revision')->default(0);
            $t->unsignedBigInteger('active_student_key')->nullable()->storedAs("CASE WHEN status = 'in_progress' THEN student_profile_id ELSE NULL END");
            $t->unique(['tenant_id', 'assessment_id', 'active_student_key'], 'attempt_active_student_uq');
        });
        T::create('assessment_groups', function (Blueprint $t): void {
            $t->unsignedBigInteger('assessment_id');
            $t->unsignedBigInteger('group_id');
            T::foreign($t, 'assessment_id', 'assessments');
            T::foreign($t, 'group_id', 'groups');
            $t->unique(['tenant_id', 'assessment_id', 'group_id'], 'assessment_group_uq');
        });
        DB::table('assessments')->orderBy('id')->chunkById(200, function ($rows): void {
            DB::table('assessment_groups')->insert($rows->map(fn ($r) => ['tenant_id' => $r->tenant_id, 'assessment_id' => $r->id, 'group_id' => $r->group_id, 'created_at' => now(), 'updated_at' => now()])->all());
        });
    }

    public function down(): void
    {
        // Refuse rollback once repeated-attempt history exists; never discard it to fit the old schema.
        if (DB::table('assessment_attempts')->where('attempt_number', '>', 1)->exists()) {
            throw new RuntimeException('Repeated attempts exist; retain the assessment workflow migration.');
        }
        Schema::dropIfExists('assessment_groups');
        Schema::table('assessment_attempts', function (Blueprint $t): void {
            $t->dropUnique('attempt_active_student_uq');
            $t->dropColumn(['active_student_key', 'save_revision']);
        });
        DB::statement('ALTER TABLE assessment_attempts DROP CHECK attempts_number_ck');
        T::check('assessment_attempts', 'attempts_number_ck', 'attempt_number = 1');
        DB::statement('ALTER TABLE assessments DROP CHECK assessment_attempt_limit_ck');
        Schema::table('assessments', fn (Blueprint $t) => $t->dropColumn(['allowed_attempts', 'edit_revision']));
    }
};
