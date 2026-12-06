<?php

use App\Support\TenantSchema as T;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        T::create('school_years', function (Blueprint $t): void {
            $t->string('name_ar');
            $t->string('name_en');
            $t->date('starts_on');
            $t->date('ends_on');
            $t->softDeletes();
            $t->unique(['tenant_id', 'starts_on']);
        });
        T::create('terms', function (Blueprint $t): void {
            $t->unsignedBigInteger('school_year_id');
            $t->string('name_ar');
            $t->string('name_en');
            $t->date('starts_on');
            $t->date('ends_on');
            $t->softDeletes();
            T::foreign($t, 'school_year_id', 'school_years');
            $t->unique(['tenant_id', 'school_year_id', 'id']);
            $t->unique(['tenant_id', 'school_year_id', 'starts_on']);
        });
        foreach (['grade_levels', 'subjects'] as $name) {
            T::create($name, function (Blueprint $t): void {
                $t->string('name_ar');
                $t->string('name_en');
                $t->string('code', 32);
                $t->unsignedSmallInteger('position')->default(0);
                $t->softDeletes();
                $t->unique(['tenant_id', 'code']);
            });
        }
        T::create('groups', function (Blueprint $t): void {
            $t->unsignedBigInteger('school_year_id');
            $t->unsignedBigInteger('term_id')->nullable();
            $t->unsignedBigInteger('grade_level_id');
            $t->unsignedBigInteger('subject_id');
            $t->string('name_ar');
            $t->string('name_en');
            $t->text('description_ar')->nullable();
            $t->text('description_en')->nullable();
            $t->string('location')->nullable();
            $t->string('status', 32)->default('active');
            $t->softDeletes();
            foreach (['school_year_id' => 'school_years', 'grade_level_id' => 'grade_levels', 'subject_id' => 'subjects'] as $column => $parent) {
                T::foreign($t, $column, $parent);
            }
            $t->foreign(['tenant_id', 'school_year_id', 'term_id'], 'groups_year_term_fk')->references(['tenant_id', 'school_year_id', 'id'])->on('terms')->restrictOnDelete();
            $t->index(['tenant_id', 'school_year_id', 'status']);
        });
        T::create('enrollments', function (Blueprint $t): void {
            $t->unsignedBigInteger('group_id');
            $t->unsignedBigInteger('student_profile_id');
            $t->timestamp('joined_at');
            $t->timestamp('left_at')->nullable();
            T::foreign($t, 'group_id', 'groups');
            T::foreign($t, 'student_profile_id', 'student_profiles');
            $t->unique(['tenant_id', 'group_id', 'student_profile_id'], 'enrollments_group_student_uq');
            $t->index(['tenant_id', 'student_profile_id', 'left_at']);
        });
        T::create('class_sessions', function (Blueprint $t): void {
            $t->unsignedBigInteger('group_id');
            $t->string('title_ar');
            $t->string('title_en');
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->string('location')->nullable();
            $t->string('status', 32)->default('scheduled');
            $t->text('cancel_reason')->nullable();
            T::foreign($t, 'group_id', 'groups');
            $t->index(['tenant_id', 'starts_at', 'status']);
            $t->index(['tenant_id', 'group_id', 'starts_at']);
        });
        T::create('session_roster_entries', function (Blueprint $t): void {
            $t->unsignedBigInteger('class_session_id');
            $t->unsignedBigInteger('student_profile_id');
            T::foreign($t, 'class_session_id', 'class_sessions');
            T::foreign($t, 'student_profile_id', 'student_profiles');
            $t->unique(['tenant_id', 'class_session_id', 'student_profile_id'], 'session_roster_student_uq');
            $t->index(['tenant_id', 'student_profile_id', 'class_session_id'], 'roster_student_session_ix');
        });
        T::create('attendance_records', function (Blueprint $t): void {
            $t->unsignedBigInteger('class_session_id');
            $t->unsignedBigInteger('student_profile_id');
            $t->string('status', 32);
            $t->string('source', 16)->default('manual');
            $t->timestamp('marked_at');
            $t->unsignedBigInteger('marked_by_user_id')->nullable();
            $t->foreignId('marked_by_admin_id')->nullable()->constrained('platform_admins')->restrictOnDelete();
            $t->text('note')->nullable();
            $t->foreign(['tenant_id', 'class_session_id', 'student_profile_id'], 'attendance_roster_fk')->references(['tenant_id', 'class_session_id', 'student_profile_id'])->on('session_roster_entries')->restrictOnDelete();
            T::owner($t, 'marked_by_user_id');
            $t->unique(['tenant_id', 'class_session_id', 'student_profile_id'], 'attendance_session_student_uq');
            $t->index(['tenant_id', 'student_profile_id', 'marked_at']);
        });
        foreach (['school_years', 'terms'] as $name) {
            T::check($name, $name.'_dates_ck', 'ends_on >= starts_on');
        }
        T::check('enrollments', 'enrollments_dates_ck', 'left_at IS NULL OR left_at >= joined_at');
        T::check('class_sessions', 'sessions_dates_ck', 'ends_at > starts_at');
        T::values('groups', 'status', ['active', 'archived']);
        T::values('class_sessions', 'status', ['scheduled', 'completed', 'cancelled']);
        T::values('attendance_records', 'status', ['present', 'late', 'absent', 'excused']);
        T::values('attendance_records', 'source', ['manual', 'qr']);
        T::check('attendance_records', 'attendance_actor_ck', '(marked_by_user_id IS NULL) <> (marked_by_admin_id IS NULL)');
        T::values('attendance_records', 'marked_by_user_role', ['owner']);
    }

    public function down(): void
    {
        foreach (['attendance_records', 'session_roster_entries', 'class_sessions', 'enrollments', 'groups', 'subjects', 'grade_levels', 'terms', 'school_years'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
