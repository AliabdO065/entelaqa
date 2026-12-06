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
        foreach (['tenant_slugs', 'student_slugs', 'portfolio_handles'] as $table) {
            $column = $table === 'portfolio_handles' ? 'handle' : 'slug';
            if (DB::table($table)->where($column, 'finance')->exists()) {
                throw new RuntimeException('The finance system slug is already reserved; resolve explicitly.');
            }
        }
        T::create('student_fee_plans', function (Blueprint $t): void {
            $t->unsignedBigInteger('student_profile_id');
            T::foreign($t, 'student_profile_id', 'student_profiles');
            $t->string('kind', 16);
            $t->decimal('amount', 12, 2);
            $t->date('starts_on');
            $t->date('ended_on')->nullable();
            $t->dateTime('ended_at')->nullable();
            $t->string('label', 120)->nullable();
            $t->uuid('request_key');
            $t->char('request_hash', 64);
            $t->unsignedBigInteger('active_student_key')->nullable()->storedAs('IF(ended_on IS NULL, student_profile_id, NULL)');
            $t->unique(['tenant_id', 'active_student_key'], 'fee_plan_current_uq');
            $t->unique(['tenant_id', 'id', 'student_profile_id', 'kind'], 'fee_plan_student_uq');
            $t->unique(['tenant_id', 'student_profile_id', 'request_key'], 'fee_plan_request_uq');
            $t->index(['tenant_id', 'request_key'], 'fee_plan_batch_ix');
            $t->index(['tenant_id', 'student_profile_id', 'starts_on']);
        });
        T::values('student_fee_plans', 'kind', ['monthly', 'session', 'course']);
        T::check('student_fee_plans', 'fee_plan_amount_ck', 'amount > 0');
        T::check('student_fee_plans', 'fee_plan_dates_ck', 'ended_on IS NULL OR ended_on >= starts_on');
        T::check('student_fee_plans', 'fee_plan_end_shape_ck', '(ended_on IS NULL AND ended_at IS NULL) OR (ended_on IS NOT NULL AND ended_at IS NOT NULL)');
        T::create('student_fee_charges', function (Blueprint $t): void {
            $t->unsignedBigInteger('student_profile_id');
            T::foreign($t, 'student_profile_id', 'student_profiles');
            $t->unsignedBigInteger('student_fee_plan_id');
            $t->foreign(['tenant_id', 'student_fee_plan_id', 'student_profile_id', 'kind'], 'fee_charge_plan_fk')->references(['tenant_id', 'id', 'student_profile_id', 'kind'])->on('student_fee_plans')->restrictOnDelete();
            $t->unsignedBigInteger('class_session_id')->nullable();
            T::foreign($t, 'class_session_id', 'class_sessions');
            $t->string('source_key', 80);
            $t->string('kind', 16);
            $t->date('due_on');
            $t->decimal('amount', 12, 2);
            $t->unsignedInteger('revision')->default(1);
            $t->unique(['tenant_id', 'student_profile_id', 'source_key'], 'fee_charge_source_uq');
            $t->unique(['tenant_id', 'student_profile_id', 'class_session_id'], 'fee_charge_lesson_uq');
            $t->unique(['tenant_id', 'id', 'student_profile_id'], 'fee_charge_student_uq');
            $t->index(['tenant_id', 'due_on', 'student_profile_id'], 'fee_charge_report_ix');
            $t->index(['tenant_id', 'student_profile_id', 'due_on', 'id'], 'fee_charge_student_date_ix');
        });
        T::values('student_fee_charges', 'kind', ['monthly', 'session', 'course']);
        T::check('student_fee_charges', 'fee_charge_amount_ck', 'amount >= 0');
        T::check('student_fee_charges', 'fee_charge_session_ck', "(kind = 'session' AND class_session_id IS NOT NULL) OR (kind <> 'session' AND class_session_id IS NULL)");
        T::create('finance_entries', function (Blueprint $t): void {
            $t->unsignedBigInteger('student_profile_id')->nullable();
            T::foreign($t, 'student_profile_id', 'student_profiles');
            $t->string('kind', 16);
            $t->decimal('amount', 12, 2);
            $t->date('paid_on');
            $t->string('category', 24);
            $t->text('description')->nullable();
            $t->uuid('request_key');
            $t->char('request_hash', 64);
            $t->dateTime('voided_at')->nullable();
            $t->text('void_reason')->nullable();
            $t->unsignedBigInteger('created_by_user_id')->nullable();
            T::owner($t, 'created_by_user_id');
            $t->foreignId('created_by_admin_id')->nullable()->constrained('platform_admins')->restrictOnDelete();
            $t->unique(['tenant_id', 'request_key'], 'finance_request_uq');
            $t->unique(['tenant_id', 'id', 'student_profile_id'], 'finance_entry_student_uq');
            $t->index(['tenant_id', 'paid_on', 'voided_at', 'kind'], 'finance_report_ix');
        });
        T::create('finance_allocations', function (Blueprint $t): void {
            $t->unsignedBigInteger('student_profile_id');
            $t->unsignedBigInteger('finance_entry_id');
            $t->unsignedBigInteger('student_fee_charge_id');
            $t->decimal('amount', 12, 2);
            $t->foreign(['tenant_id', 'finance_entry_id', 'student_profile_id'], 'finance_allocation_receipt_fk')->references(['tenant_id', 'id', 'student_profile_id'])->on('finance_entries')->restrictOnDelete();
            $t->foreign(['tenant_id', 'student_fee_charge_id', 'student_profile_id'], 'finance_allocation_charge_fk')->references(['tenant_id', 'id', 'student_profile_id'])->on('student_fee_charges')->restrictOnDelete();
            $t->unique(['tenant_id', 'finance_entry_id', 'student_fee_charge_id'], 'finance_allocation_uq');
            $t->index(['tenant_id', 'student_fee_charge_id'], 'finance_allocation_charge_ix');
            $t->index(['tenant_id', 'student_profile_id', 'student_fee_charge_id'], 'finance_allocation_student_ix');
        });
        T::check('finance_allocations', 'finance_allocation_amount_ck', 'amount > 0');
        Schema::create('platform_finance_entries', function (Blueprint $t): void {
            $t->id();
            $t->string('kind', 16);
            $t->decimal('amount', 12, 2);
            $t->date('paid_on');
            $t->string('category', 24);
            $t->text('description')->nullable();
            $t->uuid('request_key')->unique();
            $t->char('request_hash', 64);
            $t->dateTime('voided_at')->nullable();
            $t->text('void_reason')->nullable();
            $t->foreignId('created_by_admin_id')->constrained('platform_admins')->restrictOnDelete();
            $t->timestamps();
            $t->index(['paid_on', 'voided_at', 'kind'], 'platform_finance_report_ix');
        });
        foreach (['finance_entries', 'platform_finance_entries'] as $table) {
            T::values($table, 'kind', ['receipt', 'expense']);
            T::check($table, $table.'_amount_ck', 'amount > 0');
            T::check($table, $table.'_void_ck', '(voided_at IS NULL AND void_reason IS NULL) OR (voided_at IS NOT NULL AND void_reason IS NOT NULL)');
        }
        T::check('finance_entries', 'finance_entry_shape_ck', "(kind = 'receipt' AND student_profile_id IS NOT NULL AND category = 'student_fee') OR (kind = 'expense' AND student_profile_id IS NULL AND category <> 'student_fee')");
        T::check('finance_entries', 'finance_entry_actor_ck', '(created_by_user_id IS NULL) <> (created_by_admin_id IS NULL)');
        $expenseCategories = ['rent', 'transport', 'materials', 'salaries', 'hosting', 'marketing', 'utilities', 'other'];
        T::values('finance_entries', 'category', ['student_fee', ...$expenseCategories]);
        T::values('platform_finance_entries', 'category', ['platform_income', ...$expenseCategories]);
        T::check('platform_finance_entries', 'platform_finance_shape_ck', "(kind = 'receipt' AND category = 'platform_income') OR (kind = 'expense' AND category <> 'platform_income')");
    }

    public function down(): void
    {
        foreach (['student_fee_plans', 'finance_entries', 'platform_finance_entries'] as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException('Finance history must not be discarded by rollback.');
            }
        }
        foreach (['finance_allocations', 'finance_entries', 'student_fee_charges', 'student_fee_plans', 'platform_finance_entries'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
