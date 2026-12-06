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
        T::create('student_cards', function (Blueprint $t): void {
            $t->unsignedBigInteger('student_profile_id');
            $t->char('identifier', 32)->charset('ascii')->collation('ascii_bin')->unique();
            $t->timestamp('revoked_at')->nullable();
            $t->unsignedBigInteger('active_student_key')->nullable()->storedAs('CASE WHEN revoked_at IS NULL THEN student_profile_id ELSE NULL END');
            $t->unique(['tenant_id', 'active_student_key'], 'card_current_student_uq');
            T::foreign($t, 'student_profile_id', 'student_profiles');
            $t->index(['tenant_id', 'student_profile_id', 'revoked_at']);
        });
        T::check('student_cards', 'card_identifier_ck', "REGEXP_LIKE(CONVERT(identifier USING utf8mb4), '^[a-f0-9]{32}$', 'c')");
        DB::table('student_profiles')->orderBy('id')->chunkById(200, function ($rows): void {
            DB::table('student_cards')->insert($rows->map(fn ($p) => ['tenant_id' => $p->tenant_id, 'student_profile_id' => $p->id, 'identifier' => bin2hex(random_bytes(16)), 'created_at' => now(), 'updated_at' => now()])->all());
        });
        Schema::table('class_sessions', function (Blueprint $t): void {
            $t->timestamp('attendance_opened_at')->nullable();
            $t->timestamp('attendance_closes_at')->nullable();
            $t->timestamp('attendance_closed_at')->nullable();
            $t->unsignedInteger('attendance_window_version')->default(0);
        });
        Schema::table('attendance_records', fn (Blueprint $t) => $t->unsignedInteger('revision')->default(1));
        T::create('attendance_changes', function (Blueprint $t): void {
            $t->unsignedBigInteger('attendance_record_id');
            T::foreign($t, 'attendance_record_id', 'attendance_records');
            $t->unsignedInteger('revision');
            $t->string('kind', 16)->default('recorded');
            $t->string('previous_status', 32)->nullable();
            $t->string('status', 32);
            $t->string('source', 16);
            $t->text('reason')->nullable();
            $t->unsignedBigInteger('actor_user_id')->nullable();
            T::owner($t, 'actor_user_id');
            $t->foreignId('actor_admin_id')->nullable()->constrained('platform_admins')->restrictOnDelete();
            $t->timestamp('occurred_at');
            $t->unique(['tenant_id', 'attendance_record_id', 'revision'], 'attendance_change_revision_uq');
        });
        T::values('attendance_changes', 'kind', ['baseline', 'recorded', 'corrected']);
        T::values('attendance_changes', 'status', ['present', 'absent', 'late', 'excused']);
        T::values('attendance_changes', 'source', ['manual', 'qr']);
        T::values('attendance_changes', 'actor_user_role', ['owner']);
        T::check('attendance_changes', 'attendance_change_actor_ck', '(actor_user_id IS NULL) <> (actor_admin_id IS NULL)');
        T::check('attendance_changes', 'attendance_change_previous_ck', "previous_status IS NULL OR previous_status IN ('present','absent','late','excused')");
        DB::table('attendance_records')->orderBy('id')->chunkById(200, function ($rows): void {
            DB::table('attendance_changes')->insert($rows->map(fn ($r) => ['tenant_id' => $r->tenant_id, 'attendance_record_id' => $r->id, 'revision' => 1, 'kind' => 'baseline', 'previous_status' => null,
                'status' => $r->status, 'source' => $r->source, 'reason' => null, 'actor_user_id' => $r->marked_by_user_id, 'actor_admin_id' => $r->marked_by_admin_id,
                'occurred_at' => $r->marked_at, 'created_at' => now(), 'updated_at' => now()])->all());
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_changes');
        Schema::table('attendance_records', fn (Blueprint $t) => $t->dropColumn('revision'));
        Schema::table('class_sessions', fn (Blueprint $t) => $t->dropColumn(['attendance_opened_at', 'attendance_closes_at', 'attendance_closed_at', 'attendance_window_version']));
        Schema::dropIfExists('student_cards');
    }
};
