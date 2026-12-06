<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->index(['mobile', 'tenant_id'], 'users_mobile_directory_ix');
            $table->index(['username', 'tenant_id'], 'users_username_directory_ix');
        });
        Schema::table('student_profiles', fn (Blueprint $table) => $table->index(['slug', 'tenant_id'], 'student_slug_directory_ix'));
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('users_mobile_directory_ix');
            $table->dropIndex('users_username_directory_ix');
        });
        Schema::table('student_profiles', fn (Blueprint $table) => $table->dropIndex('student_slug_directory_ix'));
    }
};
