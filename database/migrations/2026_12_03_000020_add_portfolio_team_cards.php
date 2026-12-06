<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portfolios', fn (Blueprint $t) => $t->json('team')->nullable());
    }

    public function down(): void
    {
        if (DB::table('portfolios')->whereNotNull('team')->whereRaw('JSON_LENGTH(team) > 0')->exists()) {
            throw new RuntimeException('Existing team presentation must be retained.');
        }
        Schema::table('portfolios', fn (Blueprint $t) => $t->dropColumn('team'));
    }
};
