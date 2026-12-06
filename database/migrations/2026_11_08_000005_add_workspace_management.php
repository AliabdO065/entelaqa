<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->string('email', 254)->nullable());
        Schema::table('tenants', function (Blueprint $t): void {
            foreach (['headline', 'introduction', 'experience'] as $field) {
                $t->text($field.'_ar')->nullable();
                $t->text($field.'_en')->nullable();
            }
            $t->json('specializations')->nullable();
            $t->json('public_grade_levels')->nullable();
            $t->string('avatar_path')->nullable();
        });
        Schema::create('tenant_slugs', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $t->string('slug', 64)->charset('ascii')->collation('ascii_bin')->unique();
            $t->timestamps();
        });
        DB::table('tenants')->orderBy('id')->chunkById(200, function ($tenants): void {
            foreach ($tenants as $tenant) {
                DB::table('tenant_slugs')->insert(['tenant_id' => $tenant->id, 'slug' => $tenant->slug, 'created_at' => now(), 'updated_at' => now()]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_slugs');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('email'));
        Schema::table('tenants', fn (Blueprint $t) => $t->dropColumn(['headline_ar', 'headline_en', 'introduction_ar', 'introduction_en', 'experience_ar', 'experience_en', 'specializations', 'public_grade_levels', 'avatar_path']));
    }
};
