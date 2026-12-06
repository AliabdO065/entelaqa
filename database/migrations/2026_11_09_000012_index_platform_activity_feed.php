<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_logs', fn (Blueprint $table) => $table->index(['occurred_at', 'id'], 'activity_platform_recent_ix'));
    }

    public function down(): void
    {
        Schema::table('activity_logs', fn (Blueprint $table) => $table->dropIndex('activity_platform_recent_ix'));
    }
};
