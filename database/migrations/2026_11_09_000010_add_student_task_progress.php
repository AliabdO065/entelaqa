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
        Schema::table('tasks', function (Blueprint $t): void {
            $t->text('description_ar')->nullable();
            $t->text('description_en')->nullable();
            $t->string('priority', 16)->default('normal');
            $t->unsignedInteger('edit_revision')->default(1);
        });
        T::values('tasks', 'priority', ['low', 'normal', 'high']);
        Schema::table('task_assignments', function (Blueprint $t): void {
            $t->string('progress_status', 16)->default('todo');
            $t->unsignedInteger('progress_revision')->default(1);
            $t->timestamp('completed_at')->nullable();
            $t->timestamp('status_changed_at')->nullable();
            $t->index(['tenant_id', 'student_profile_id', 'progress_status'], 'task_student_progress_ix');
        });
        T::values('task_assignments', 'progress_status', ['todo', 'in_progress', 'done']);
        T::check('task_assignments', 'task_completion_ck', "(progress_status = 'done' AND completed_at IS NOT NULL) OR (progress_status <> 'done' AND completed_at IS NULL)");
        T::create('task_assignment_changes', function (Blueprint $t): void {
            $t->unsignedBigInteger('task_assignment_id');
            T::foreign($t, 'task_assignment_id', 'task_assignments');
            $t->unsignedInteger('revision');
            $t->string('previous_status', 16);
            $t->string('status', 16);
            $t->unsignedBigInteger('actor_user_id');
            T::foreign($t, 'actor_user_id', 'users');
            $t->timestamp('occurred_at');
            $t->unique(['tenant_id', 'task_assignment_id', 'revision'], 'task_change_revision_uq');
        });
        T::values('task_assignment_changes', 'previous_status', ['todo', 'in_progress', 'done']);
        T::values('task_assignment_changes', 'status', ['todo', 'in_progress', 'done']);
    }

    public function down(): void
    {
        if (DB::table('task_assignment_changes')->exists()) {
            throw new RuntimeException('Task progress history exists; retain this migration.');
        }
        Schema::dropIfExists('task_assignment_changes');
        DB::statement('ALTER TABLE task_assignments DROP CHECK task_completion_ck');
        DB::statement('ALTER TABLE task_assignments DROP CHECK task_assignments_progress_status_ck');
        Schema::table('task_assignments', function (Blueprint $t): void {
            $t->dropIndex('task_student_progress_ix');
            $t->dropColumn(['progress_status', 'progress_revision', 'completed_at', 'status_changed_at']);
        });
        DB::statement('ALTER TABLE tasks DROP CHECK tasks_priority_ck');
        Schema::table('tasks', fn (Blueprint $t) => $t->dropColumn(['description_ar', 'description_en', 'priority', 'edit_revision']));
    }
};
