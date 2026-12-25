<?php

use App\Support\TenantSchema as T;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner request (2026-12-25): personal study tools for students (planner, focus timer, review cards,
 * notebook and own grade tracker). A platform administrator enables each tool per workspace; the data
 * is private to the student who wrote it. Additive: every workspace starts with no tool enabled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $t): void {
            $t->json('study_tools')->nullable();
        });
        $student = function (Blueprint $t): void {
            $t->unsignedBigInteger('student_profile_id');
            $t->index(['tenant_id', 'student_profile_id', 'id']);
            T::foreign($t, 'student_profile_id', 'student_profiles');
        };
        T::create('study_items', function (Blueprint $t) use ($student): void {
            $student($t);
            $t->string('kind', 16);
            $t->string('title', 190);
            $t->string('subject', 80)->nullable();
            $t->date('due_on')->nullable();
            $t->dateTime('done_at')->nullable();
        });
        T::values('study_items', 'kind', ['goal', 'task', 'exam']);
        T::create('study_sessions', function (Blueprint $t) use ($student): void {
            $student($t);
            $t->string('client_key', 36);
            $t->string('subject', 80)->nullable();
            $t->unsignedSmallInteger('minutes');
            $t->date('studied_on');
            $t->unique(['tenant_id', 'student_profile_id', 'client_key'], 'study_sessions_client_uq');
            $t->index(['tenant_id', 'student_profile_id', 'studied_on'], 'study_sessions_day_ix');
        });
        T::create('study_cards', function (Blueprint $t) use ($student): void {
            $student($t);
            $t->string('deck', 80);
            $t->string('front', 500);
            $t->string('back', 1000);
            $t->unsignedTinyInteger('box')->default(1);
            $t->date('due_on');
            $t->unsignedInteger('reviews')->default(0);
            $t->dateTime('reviewed_at')->nullable();
            $t->index(['tenant_id', 'student_profile_id', 'due_on'], 'study_cards_due_ix');
        });
        T::create('study_notes', function (Blueprint $t) use ($student): void {
            $student($t);
            $t->string('subject', 80)->nullable();
            $t->string('title', 190);
            $t->text('body');
            $t->unsignedInteger('revision')->default(1);
        });
        T::create('study_grades', function (Blueprint $t) use ($student): void {
            $student($t);
            $t->string('subject', 80);
            $t->string('title', 190);
            $t->decimal('score', 8, 2);
            $t->decimal('max_score', 8, 2);
            $t->date('taken_on')->nullable();
        });
        T::create('study_days', function (Blueprint $t) use ($student): void {
            $student($t);
            $t->date('day');
            $t->unique(['tenant_id', 'student_profile_id', 'day'], 'study_days_uq');
        });
    }

    public function down(): void
    {
        foreach (['study_items', 'study_sessions', 'study_cards', 'study_notes', 'study_grades', 'study_days'] as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException('Students have saved study data. Rollback refused to avoid deleting it.');
            }
        }
        foreach (['study_days', 'study_grades', 'study_notes', 'study_cards', 'study_sessions', 'study_items'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('tenants', function (Blueprint $t): void {
            $t->dropColumn('study_tools');
        });
    }
};
