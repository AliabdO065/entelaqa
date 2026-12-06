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
        foreach (['tenant_slugs', 'student_slugs'] as $table) {
            if (DB::table($table)->whereIn('slug', ['p', 'portfolio'])->exists()) {
                throw new RuntimeException('A portfolio system path is reserved by an existing identity.');
            }
        }
        T::create('portfolios', function (Blueprint $t): void {
            $t->unsignedBigInteger('user_id');
            T::foreign($t, 'user_id', 'users');
            $t->unique(['tenant_id', 'user_id']);
            $t->string('handle', 40)->collation('ascii_bin')->unique();
            foreach (['name', 'headline'] as $field) {
                foreach (['ar', 'en'] as $lang) {
                    $t->string($field.'_'.$lang, 160);
                }
            }
            $t->text('bio_ar');
            $t->text('bio_en');
            $t->json('skills');
            $t->json('services');
            $t->string('brand_mode', 12)->default('text');
            $t->string('brand_label', 12)->nullable();
            $t->string('image_path')->nullable();
            $t->boolean('published')->default(false);
            $t->unsignedInteger('revision')->default(1);
        });
        T::values('portfolios', 'brand_mode', ['photo', 'logo', 'text']);
        T::create('portfolio_handles', function (Blueprint $t): void {
            $t->unsignedBigInteger('portfolio_id');
            T::foreign($t, 'portfolio_id', 'portfolios');
            $t->string('handle', 40)->collation('ascii_bin')->unique();
        });
    }

    public function down(): void
    {
        if (DB::table('portfolios')->exists()) {
            throw new RuntimeException('Portfolio history must be preserved.');
        }
        Schema::dropIfExists('portfolio_handles');
        Schema::dropIfExists('portfolios');
    }
};
