<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['group_schedules', 'class_sessions'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->text('meeting_url')->nullable());
        }
    }

    public function down(): void
    {
        foreach (['group_schedules', 'class_sessions'] as $table) {
            if (DB::table($table)->whereNotNull('meeting_url')->exists()) {
                throw new RuntimeException('Meeting links contain authored data. Rollback refused.');
            }
        }
        foreach (['group_schedules', 'class_sessions'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('meeting_url'));
        }
    }
};
