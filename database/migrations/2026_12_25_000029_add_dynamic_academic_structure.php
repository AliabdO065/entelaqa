<?php

use App\Support\TenantSchema as T;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner request: each workspace chooses which academic layers it uses (year, term, level, subject)
 * and what they are called, and can open private one-to-one classes for a single student.
 * Additive only: NULL structure keeps the existing school behaviour for every workspace.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $t): void {
            $t->json('academic_structure')->nullable();
        });
        Schema::table('groups', function (Blueprint $t): void {
            $t->unsignedBigInteger('private_student_profile_id')->nullable();
            $t->index(['tenant_id', 'private_student_profile_id']);
            T::foreign($t, 'private_student_profile_id', 'student_profiles');
        });
    }

    public function down(): void
    {
        if (DB::table('groups')->whereNotNull('private_student_profile_id')->exists() || DB::table('tenants')->whereNotNull('academic_structure')->exists()) {
            throw new RuntimeException('Private classes or custom academic structures exist. Rollback refused to avoid data loss.');
        }
        Schema::table('groups', function (Blueprint $t): void {
            $t->dropForeign('groups_private_student_profile_id_fk');
            $t->dropIndex(['tenant_id', 'private_student_profile_id']);
            $t->dropColumn('private_student_profile_id');
        });
        Schema::table('tenants', function (Blueprint $t): void {
            $t->dropColumn('academic_structure');
        });
    }
};
