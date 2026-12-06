<?php

namespace Database\Factories;

use App\Models\PlatformActivityLog;
use Illuminate\Database\Eloquent\Factories\Factory;

class PlatformActivityLogFactory extends Factory
{
    protected $model = PlatformActivityLog::class;

    public function definition(): array
    {
        return [
            'action' => 'system.sample.created',
            'occurred_at' => '2026-11-07 08:00:00',
            'metadata' => ['sample' => true],
        ];
    }
}
