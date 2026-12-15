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
        T::create('student_reports', function (Blueprint $t) {
            $t->unsignedBigInteger('student_profile_id');
            T::foreign($t, 'student_profile_id', 'student_profiles');
            $t->string('title', 160);
            $t->date('reported_on');
            $t->string('path')->unique();
            $t->string('original_name', 180);
            $t->string('mime', 80);
            $t->unsignedBigInteger('size');
            $t->unsignedBigInteger('uploaded_by_user_id')->nullable();
            T::foreign($t, 'uploaded_by_user_id', 'users');
            $t->foreignId('uploaded_by_admin_id')->nullable()->constrained('platform_admins')->restrictOnDelete();
            $t->softDeletes();
            $t->index(['tenant_id', 'student_profile_id', 'deleted_at', 'id'], 'reports_student_idx');
        });
        T::check('student_reports', 'reports_uploader_ck', '(uploaded_by_user_id IS NULL) <> (uploaded_by_admin_id IS NULL)');
        T::create('instructor_salary_plans', function (Blueprint $t) {
            $t->unsignedBigInteger('teacher_id');
            $t->string('teacher_role', 32)->default('instructor');
            $t->foreign(['tenant_id', 'teacher_id', 'teacher_role'], 'salary_plan_teacher_fk')->references(['tenant_id', 'id', 'role'])->on('users')->restrictOnDelete();
            $t->unique(['tenant_id', 'teacher_id', 'id'], 'salary_plan_teacher_uq');
            $t->date('effective_month');
            $t->string('basis', 16);
            $t->decimal('rate', 12, 2);
            $t->unsignedInteger('revision')->default(1);
            $t->unique(['tenant_id', 'teacher_id', 'effective_month'], 'salary_plan_month_uq');
        });
        T::values('instructor_salary_plans', 'basis', ['monthly', 'session', 'percentage']);
        T::check('instructor_salary_plans', 'salary_plan_rate_ck', "rate >= 0 AND (basis <> 'percentage' OR rate <= 100) AND DAYOFMONTH(effective_month)=1 AND teacher_role='instructor'");
        T::create('instructor_salary_statements', function (Blueprint $t) {
            $t->unsignedBigInteger('teacher_id');
            T::foreign($t, 'teacher_id', 'users');
            $t->unsignedBigInteger('plan_id');
            $t->foreign(['tenant_id', 'teacher_id', 'plan_id'], 'salary_statement_plan_teacher_fk')->references(['tenant_id', 'teacher_id', 'id'])->on('instructor_salary_plans')->restrictOnDelete();
            $t->date('month');
            $t->string('basis', 16);
            $t->decimal('rate', 12, 2);
            $t->unsignedInteger('units');
            $t->decimal('basis_amount', 14, 2);
            $t->decimal('amount', 14, 2);
            $t->unsignedBigInteger('finance_entry_id');
            T::foreign($t, 'finance_entry_id', 'finance_entries');
            $t->unique(['tenant_id', 'teacher_id', 'month'], 'salary_statement_month_uq');
            $t->unique(['tenant_id', 'finance_entry_id'], 'salary_statement_entry_uq');
            $t->uuid('request_key');
            $t->unique(['tenant_id', 'request_key'], 'salary_statement_request_uq');
        });
        T::check('instructor_salary_statements', 'salary_statement_amount_ck', 'amount > 0 AND basis_amount >= 0 AND rate >= 0 AND DAYOFMONTH(month)=1');
        T::values('instructor_salary_statements', 'basis', ['monthly', 'session', 'percentage']);
        T::create('instructor_salary_sources', function (Blueprint $t) {
            $t->unsignedBigInteger('statement_id');
            T::foreign($t, 'statement_id', 'instructor_salary_statements');
            $t->unsignedBigInteger('class_session_id')->nullable();
            T::foreign($t, 'class_session_id', 'class_sessions');
            $t->unsignedBigInteger('finance_entry_id')->nullable();
            T::foreign($t, 'finance_entry_id', 'finance_entries');
            $t->decimal('amount', 14, 2);
            $t->unique(['tenant_id', 'class_session_id'], 'salary_session_once_uq');
            $t->unique(['tenant_id', 'finance_entry_id'], 'salary_receipt_once_uq');
        });
        T::check('instructor_salary_sources', 'salary_source_shape_ck', '(class_session_id IS NULL) <> (finance_entry_id IS NULL)');
    }

    public function down(): void
    {
        foreach (['student_reports', 'instructor_salary_plans', 'instructor_salary_statements', 'instructor_salary_sources'] as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException('Reports or salary history exists. Rollback refused.');
            }
        }foreach (['instructor_salary_sources', 'instructor_salary_statements', 'instructor_salary_plans', 'student_reports'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
