<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(InitialSuperAdminSeeder::class);
        $this->call(InitialTeacherWorkspaceSeeder::class);
    }
}
