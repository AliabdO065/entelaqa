<?php

use App\Support\TenantSchema as T;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        T::create('tasks', function (Blueprint $t): void {
            $t->string('title_ar');
            $t->string('title_en');
            $t->text('instructions_ar');
            $t->text('instructions_en');
            $t->string('status', 32)->default('draft');
            $t->timestamp('due_at')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->softDeletes();
            $t->index(['tenant_id', 'status', 'due_at']);
        });
        T::create('task_groups', function (Blueprint $t): void {
            $t->unsignedBigInteger('task_id');
            $t->unsignedBigInteger('group_id');
            T::foreign($t, 'task_id', 'tasks');
            T::foreign($t, 'group_id', 'groups');
            $t->unique(['tenant_id', 'task_id', 'group_id']);
        });
        T::create('task_assignments', function (Blueprint $t): void {
            $t->unsignedBigInteger('task_id');
            $t->unsignedBigInteger('student_profile_id');
            $t->timestamp('assigned_at');
            $t->timestamp('revoked_at')->nullable();
            T::foreign($t, 'task_id', 'tasks');
            T::foreign($t, 'student_profile_id', 'student_profiles');
            $t->unique(['tenant_id', 'task_id', 'student_profile_id'], 'task_student_assignment_uq');
            $t->index(['tenant_id', 'student_profile_id', 'revoked_at'], 'task_assignment_student_ix');
        });
        T::create('task_submissions', function (Blueprint $t): void {
            $t->unsignedBigInteger('task_assignment_id');
            $t->text('body')->nullable();
            $t->string('status', 32)->default('draft');
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('reviewed_at')->nullable();
            $t->text('feedback')->nullable();
            $t->unsignedInteger('revision')->default(1);
            $t->unsignedBigInteger('reviewed_by_user_id')->nullable();
            $t->foreignId('reviewed_by_admin_id')->nullable()->constrained('platform_admins')->restrictOnDelete();
            T::foreign($t, 'task_assignment_id', 'task_assignments');
            T::owner($t, 'reviewed_by_user_id');
            $t->unique(['tenant_id', 'task_assignment_id']);
        });
        T::create('contact_leads', function (Blueprint $t): void {
            $t->string('name', 120);
            $t->string('mobile', 16);
            $t->string('email', 254)->nullable();
            $t->string('inquiry_type', 16);
            $t->text('message');
            $t->char('locale', 2)->default('ar');
            $t->string('status', 16)->default('new');
            $t->timestamp('closed_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->softDeletes();
            $t->index(['tenant_id', 'status', 'created_at']);
            $t->index('expires_at');
        });
        T::create('activity_logs', function (Blueprint $t): void {
            $t->unsignedBigInteger('actor_user_id')->nullable();
            $t->foreignId('actor_admin_id')->nullable()->constrained('platform_admins')->restrictOnDelete();
            $t->string('action', 100);
            $t->string('subject_type', 64)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->string('request_id', 64)->nullable();
            $t->json('metadata')->nullable();
            $t->timestamp('occurred_at');
            T::foreign($t, 'actor_user_id', 'users');
            $t->index(['tenant_id', 'occurred_at']);
            $t->index(['subject_type', 'subject_id']);
        });
        Schema::create('platform_contact_leads', function (Blueprint $t): void {
            $t->id();
            $t->string('name', 120);
            $t->string('mobile', 16);
            $t->string('email', 254)->nullable();
            $t->string('inquiry_type', 16);
            $t->text('message');
            $t->char('locale', 2)->default('ar');
            $t->string('status', 16)->default('new');
            $t->timestamp('closed_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->softDeletes();
            $t->timestamps();
            $t->index(['status', 'created_at']);
            $t->index('expires_at');
        });
        Schema::create('platform_activity_logs', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('actor_admin_id')->nullable()->constrained('platform_admins')->restrictOnDelete();
            $t->string('action', 100);
            $t->string('subject_type', 64)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->string('request_id', 64)->nullable();
            $t->json('metadata')->nullable();
            $t->timestamp('occurred_at');
            $t->timestamps();
            $t->index('occurred_at');
            $t->index(['subject_type', 'subject_id']);
        });
        T::values('tasks', 'status', ['draft', 'published', 'archived']);
        T::values('task_submissions', 'status', ['draft', 'submitted', 'reviewed']);
        T::values('task_submissions', 'reviewed_by_user_role', ['owner']);
        T::check('task_submissions', 'submission_review_ck', '(reviewed_at IS NULL AND reviewed_by_user_id IS NULL AND reviewed_by_admin_id IS NULL) OR (reviewed_at IS NOT NULL AND ((reviewed_by_user_id IS NULL) <> (reviewed_by_admin_id IS NULL)))');
        T::values('contact_leads', 'inquiry_type', ['student', 'teacher', 'parent', 'other']);
        T::values('contact_leads', 'status', ['new', 'read', 'closed']);
        T::values('contact_leads', 'locale', ['ar', 'en']);
        T::values('platform_contact_leads', 'inquiry_type', ['student', 'teacher', 'parent', 'other']);
        T::values('platform_contact_leads', 'status', ['new', 'read', 'closed']);
        T::values('platform_contact_leads', 'locale', ['ar', 'en']);
        T::check('platform_activity_logs', 'platform_activity_actor_ck', "actor_admin_id IS NOT NULL OR action LIKE 'system.%'");
        T::check('activity_logs', 'activity_actor_ck', "(actor_user_id IS NOT NULL AND tenant_id IS NOT NULL AND actor_admin_id IS NULL) OR (actor_admin_id IS NOT NULL AND actor_user_id IS NULL) OR (actor_user_id IS NULL AND actor_admin_id IS NULL AND action LIKE 'system.%')");
    }

    public function down(): void
    {
        foreach (['platform_activity_logs', 'platform_contact_leads', 'activity_logs', 'contact_leads', 'task_submissions', 'task_assignments', 'task_groups', 'tasks'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
