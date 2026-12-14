<?php

use App\Support\DatabaseCompatibility;
use App\Support\TenantSchema as T;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('username', 32)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->unique(['tenant_id', 'username']);
        });

        // Add identifiers without touching credentials, account versions or history.
        DB::table('users')->select(['id', 'role'])->orderBy('id')->chunkById(500, function ($users): void {
            foreach ($users as $user) {
                DB::table('users')->where('id', $user->id)->update([
                    'username' => ($user->role === 'owner' ? 'teacher-' : 'student-').$user->id,
                ]);
            }
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->string('username', 32)->charset('ascii')->collation('ascii_bin')->nullable(false)->change();
        });
        T::check('users', 'users_username_format', DatabaseCompatibility::usernameCheck(T::isMariaDb()));
    }

    public function down(): void
    {
        T::statement('ALTER TABLE users DROP CHECK users_username_format');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'username']);
            $table->dropColumn('username');
        });
    }
};
