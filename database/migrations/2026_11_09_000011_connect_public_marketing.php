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
        foreach (['contact_leads', 'platform_contact_leads'] as $table) {
            T::statement("ALTER TABLE `$table` DROP CHECK `{$table}_status_ck`");
            DB::table($table)->where('status', 'read')->update(['status' => 'contacted']);
            T::values($table, 'status', ['new', 'contacted', 'converted', 'closed']);
            Schema::table($table, function (Blueprint $t): void {
                $t->text('private_notes')->nullable();
                $t->unsignedInteger('revision')->default(1);
            });
        }
        Schema::table('tenants', function (Blueprint $t): void {
            $t->string('public_contact_email', 254)->nullable();
            $t->string('public_address_ar', 255)->nullable();
            $t->string('public_address_en', 255)->nullable();
            $t->string('brand_color', 16)->default('indigo');
            $t->string('default_appearance', 8)->default('light');
        });
        T::values('tenants', 'brand_color', ['indigo', 'emerald']);
        T::values('tenants', 'default_appearance', ['light', 'dark']);
        Schema::create('site_settings', function (Blueprint $t): void {
            $t->unsignedTinyInteger('id')->primary();
            $t->string('name_ar', 120);
            $t->string('name_en', 120);
            $t->string('subtitle_ar', 200);
            $t->string('subtitle_en', 200);
            $t->text('bio_ar');
            $t->text('bio_en');
            $t->string('public_contact_phone', 16)->nullable();
            $t->string('public_contact_email', 254)->nullable();
            $t->string('public_address_ar', 255)->nullable();
            $t->string('public_address_en', 255)->nullable();
            $t->string('photo_path', 255)->nullable();
            $t->json('subjects')->nullable();
            $t->string('brand_color', 16)->default('indigo');
            $t->string('default_appearance', 8)->default('light');
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
        });
        T::check('site_settings', 'site_singleton_ck', 'id = 1');
        T::values('site_settings', 'brand_color', ['indigo', 'emerald']);
        T::values('site_settings', 'default_appearance', ['light', 'dark']);
        DB::table('site_settings')->insert(['id' => 1, 'name_ar' => 'انطلاقة', 'name_en' => 'Entelaqa',
            'subtitle_ar' => 'تعليم واضح، وتقدّم تراه.', 'subtitle_en' => 'Clear learning. Progress you can see.',
            'bio_ar' => 'مساحة تعليمية تجمع الاختبارات والدرجات والحضور والمهام في مكان واحد.',
            'bio_en' => 'One learning workspace for exams, grades, attendance and tasks.', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        foreach (['contact_leads', 'platform_contact_leads'] as $table) {
            if (DB::table($table)->whereNotNull('private_notes')->exists() || DB::table($table)->whereIn('status', ['contacted', 'converted'])->exists()) {
                throw new RuntimeException('Inquiry workflow data exists; retain this migration.');
            }
        }
        Schema::dropIfExists('site_settings');
        foreach (['brand_color', 'default_appearance'] as $field) {
            T::statement("ALTER TABLE tenants DROP CHECK tenants_{$field}_ck");
        }
        Schema::table('tenants', fn (Blueprint $t) => $t->dropColumn(['public_contact_email', 'public_address_ar', 'public_address_en', 'brand_color', 'default_appearance']));
        foreach (['contact_leads', 'platform_contact_leads'] as $table) {
            T::statement("ALTER TABLE `$table` DROP CHECK `{$table}_status_ck`");
            T::values($table, 'status', ['new', 'read', 'closed']);
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['private_notes', 'revision']));
        }
    }
};
