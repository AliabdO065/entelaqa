<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portfolios', fn (Blueprint $table) => $table->json('interests')->nullable());
    }

    public function down(): void
    {
        if (DB::table('portfolios')->whereNotNull('interests')->whereRaw('JSON_LENGTH(interests) > 0')->exists()) {
            throw new RuntimeException('Portfolio interests contain authored content. Rollback refused.');
        }
        Schema::table('portfolios', fn (Blueprint $table) => $table->dropColumn('interests'));
    }
};
