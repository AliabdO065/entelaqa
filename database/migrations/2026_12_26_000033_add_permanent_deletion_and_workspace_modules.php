<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner requests (2026-12-26):
 * - Students are deleted permanently instead of archived. Educational data is removed; a nameless tombstone
 *   (purged_at) keeps retained payments and the permanent slug reservation consistent.
 * - Platform administrators grant workspace modules from a dedicated permissions page (tenants.modules, NULL = all).
 * - Academic structure starts empty. Existing workspaces keep the layers that hold real records; unused hidden
 *   default records created automatically for switched-off layers are removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_profiles', function (Blueprint $t): void {
            $t->dateTime('purged_at')->nullable();
        });
        Schema::table('tenants', function (Blueprint $t): void {
            $t->json('modules')->nullable();
        });

        foreach (DB::table('tenants')->whereNull('academic_structure')->pluck('id') as $tenantId) {
            $real = [
                'school_years' => DB::table('school_years')->where('tenant_id', $tenantId)->where('starts_on', '<>', '2000-01-01')->exists(),
                'terms' => DB::table('terms')->where('tenant_id', $tenantId)->exists(),
                'grade_levels' => DB::table('grade_levels')->where('tenant_id', $tenantId)->where('code', '<>', '_default')->exists(),
                'subjects' => DB::table('subjects')->where('tenant_id', $tenantId)->where('code', '<>', '_default')->exists(),
            ];
            $real['terms'] = $real['terms'] && $real['school_years'];
            if (in_array(true, $real, true)) {
                $layers = ['groups' => ['on' => true]];
                foreach ($real as $layer => $on) {
                    $layers[$layer] = ['on' => $on];
                }
                DB::table('tenants')->where('id', $tenantId)->update(['academic_structure' => json_encode(['preset' => 'school', 'layers' => $layers])]);
            }
        }

        // Remove only unused automatic stand-ins; anything referenced by a group, term or student stays.
        DB::table('grade_levels')->where('code', '_default')
            ->whereNotExists(fn ($q) => $q->from('groups')->whereColumn('groups.tenant_id', 'grade_levels.tenant_id')->whereColumn('groups.grade_level_id', 'grade_levels.id'))
            ->whereNotExists(fn ($q) => $q->from('student_profiles')->whereColumn('student_profiles.tenant_id', 'grade_levels.tenant_id')->whereColumn('student_profiles.grade_level_id', 'grade_levels.id'))
            ->delete();
        DB::table('subjects')->where('code', '_default')
            ->whereNotExists(fn ($q) => $q->from('groups')->whereColumn('groups.tenant_id', 'subjects.tenant_id')->whereColumn('groups.subject_id', 'subjects.id'))
            ->delete();
        DB::table('school_years')->where('starts_on', '2000-01-01')
            ->whereNotExists(fn ($q) => $q->from('groups')->whereColumn('groups.tenant_id', 'school_years.tenant_id')->whereColumn('groups.school_year_id', 'school_years.id'))
            ->whereNotExists(fn ($q) => $q->from('terms')->whereColumn('terms.tenant_id', 'school_years.tenant_id')->whereColumn('terms.school_year_id', 'school_years.id'))
            ->delete();
    }

    public function down(): void
    {
        if (DB::table('student_profiles')->whereNotNull('purged_at')->exists() || DB::table('tenants')->whereNotNull('modules')->exists()) {
            throw new RuntimeException('Deleted-student tombstones or workspace permissions exist. Rollback refused.');
        }
        // Before this migration NULL meant "every layer on, default names". Return exactly such structures to NULL;
        // anything with a switched-off layer or a custom name stays and the earlier rollback keeps refusing.
        foreach (DB::table('tenants')->whereNotNull('academic_structure')->get(['id', 'academic_structure']) as $row) {
            $layers = json_decode($row->academic_structure, true)['layers'] ?? [];
            $allOn = collect(['school_years', 'terms', 'grade_levels', 'subjects'])->every(fn ($layer) => ($layers[$layer]['on'] ?? false) === true);
            $named = collect($layers)->contains(fn ($layer) => collect([$layer['one'] ?? [], $layer['many'] ?? []])->flatten()->filter(fn ($v) => is_string($v) && trim($v) !== '')->isNotEmpty());
            if ($allOn && ! $named) {
                DB::table('tenants')->where('id', $row->id)->update(['academic_structure' => null]);
            }
        }
        Schema::table('tenants', fn (Blueprint $t) => $t->dropColumn('modules'));
        Schema::table('student_profiles', fn (Blueprint $t) => $t->dropColumn('purged_at'));
    }
};
