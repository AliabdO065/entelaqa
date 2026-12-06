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
        Schema::table('student_profiles', function (Blueprint $t): void {
            $t->unsignedBigInteger('grade_level_id')->nullable();
            T::foreign($t, 'grade_level_id', 'grade_levels');
            $t->text('guardian_name')->nullable();
            $t->text('guardian_mobile')->nullable();
            $t->string('photo_path')->nullable();
            $t->text('biography')->nullable();
        });
        T::create('student_slugs', function (Blueprint $t): void {
            $t->unsignedBigInteger('student_profile_id');
            $t->string('slug', 64)->charset('ascii')->collation('ascii_bin');
            $t->unique(['tenant_id', 'slug']);
            T::foreign($t, 'student_profile_id', 'student_profiles');
        });
        DB::table('student_profiles')->orderBy('id')->chunkById(200, function ($rows): void {
            DB::table('student_slugs')->insert($rows->map(fn ($p) => ['tenant_id' => $p->tenant_id, 'student_profile_id' => $p->id, 'slug' => $p->slug, 'created_at' => now(), 'updated_at' => now()])->all());
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_slugs');
        Schema::table('student_profiles', function (Blueprint $t): void {
            $t->dropForeign('student_profiles_grade_level_id_fk');
            $t->dropColumn(['grade_level_id', 'guardian_name', 'guardian_mobile', 'photo_path', 'biography']);
        });
    }
};
