<?php

use App\Support\ReservedSlugs;
use App\Support\TenantSchema as T;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            throw new RuntimeException('This schema requires MySQL, not SQLite or MariaDB.');
        }
        $version = DB::selectOne('SELECT VERSION() AS version')->version;
        if (str_contains($version, 'MariaDB') || version_compare($version, '8.0.16', '<')) {
            throw new RuntimeException('This schema requires MySQL 8.0.16+ (8.4 recommended), not SQLite or MariaDB.');
        }
        Schema::create('tenants', function (Blueprint $t): void {
            $t->id();
            $t->string('slug', 64)->charset('ascii')->collation('ascii_bin')->unique();
            $t->string('name_ar');
            $t->string('name_en');
            $t->text('bio_ar')->nullable();
            $t->text('bio_en')->nullable();
            $t->string('public_contact_phone', 16)->nullable();
            $t->string('timezone', 64)->default('Africa/Cairo');
            $t->char('default_locale', 2)->default('ar');
            $t->string('status', 32)->default('active');
            $t->timestamp('published_at')->nullable();
            $t->softDeletes();
            $t->timestamps();
            $t->index(['status', 'published_at']);
        });
        Schema::create('platform_admins', function (Blueprint $t): void {
            $t->id();
            $this->accountColumns($t);
            $t->unique('mobile');
            $t->timestamps();
        });
        T::create('users', function (Blueprint $t): void {
            $this->accountColumns($t);
            $t->string('role', 32)->default('student');
            $t->unsignedBigInteger('owner_tenant_key')->nullable()->storedAs("CASE WHEN role = 'owner' AND deleted_at IS NULL THEN tenant_id ELSE NULL END");
            $t->unique('owner_tenant_key');
            $t->unique(['tenant_id', 'mobile']);
            $t->unique(['tenant_id', 'id', 'role']);
            $t->index(['tenant_id', 'role', 'status']);
        });
        T::create('student_profiles', function (Blueprint $t): void {
            $t->unsignedBigInteger('user_id');
            $t->string('user_role', 32)->default('student');
            $t->string('slug', 64)->charset('ascii')->collation('ascii_bin');
            $t->string('reference', 64)->nullable();
            $t->text('teacher_notes')->nullable();
            $t->softDeletes();
            $t->unique(['tenant_id', 'user_id']);
            $t->unique(['tenant_id', 'slug']);
            $t->unique(['tenant_id', 'reference']);
            $t->foreign(['tenant_id', 'user_id', 'user_role'], 'profiles_student_user_fk')->references(['tenant_id', 'id', 'role'])->on('users')->restrictOnDelete();
        });
        T::values('users', 'role', ['owner', 'student']);
        T::values('student_profiles', 'user_role', ['student']);
        foreach (['tenants', 'users', 'platform_admins'] as $name) {
            T::values($name, 'status', ['active', 'suspended', 'archived']);
        }
        foreach (['users', 'platform_admins'] as $name) {
            T::values($name, 'locale', ['ar', 'en']);
            T::values($name, 'appearance', ['light', 'dark']);
            T::check($name, $name.'_mobile_ck', "REGEXP_LIKE(mobile, '^[+][1-9][0-9]{7,14}$', 'c') AND NOT REGEXP_LIKE(mobile, '[^+0-9]', 'c')");
        }
        T::values('tenants', 'default_locale', ['ar', 'en']);
        $reserved = implode(', ', array_map(fn (string $slug): string => DB::getPdo()->quote($slug), ReservedSlugs::ALL));
        foreach (['tenants', 'student_profiles'] as $name) {
            T::check($name, $name.'_slug_ck', "CHAR_LENGTH(slug) BETWEEN 3 AND 64 AND REGEXP_LIKE(CONVERT(slug USING utf8mb4), '^[a-z0-9]+(-[a-z0-9]+)*$', 'c') AND NOT REGEXP_LIKE(CONVERT(slug USING utf8mb4), '[^a-z0-9-]', 'c') AND slug NOT IN ($reserved)");
        }
    }

    private function accountColumns(Blueprint $t): void
    {
        $t->string('name_ar');
        $t->string('name_en');
        $t->string('mobile', 16)->charset('ascii')->collation('ascii_bin');
        $t->string('password');
        $t->string('status', 32)->default('active');
        $t->char('locale', 2)->default('ar');
        $t->string('appearance', 8)->default('light');
        $t->boolean('must_change_password')->default(true);
        $t->unsignedInteger('auth_version')->default(1);
        $t->timestamp('password_changed_at')->nullable();
        $t->timestamp('last_login_at')->nullable();
        $t->rememberToken();
        $t->softDeletes();
    }

    public function down(): void
    {
        foreach (['student_profiles', 'users', 'platform_admins', 'tenants'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
