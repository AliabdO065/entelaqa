<?php

namespace Database\Factories;

use App\Models\PlatformAdmin;
use App\Models\PlatformFinanceEntry;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class PlatformFinanceEntryFactory extends Factory
{
    protected $model = PlatformFinanceEntry::class;

    public function definition(): array
    {
        return ['kind' => 'expense', 'amount' => '100.00', 'paid_on' => now()->toDateString(), 'category' => 'hosting', 'description' => 'Fictional hosting', 'request_key' => (string) Str::uuid(), 'request_hash' => hash('sha256', 'fictional factory only'), 'created_by_admin_id' => PlatformAdmin::factory()];
    }
}
