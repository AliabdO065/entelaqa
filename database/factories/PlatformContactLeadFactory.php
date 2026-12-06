<?php

namespace Database\Factories;

use App\Models\PlatformContactLead;
use Illuminate\Database\Eloquent\Factories\Factory;

class PlatformContactLeadFactory extends Factory
{
    protected $model = PlatformContactLead::class;

    public function definition(): array
    {
        return [
            'name' => 'Sample Platform Visitor',
            'mobile' => '+9990000000002',
            'email' => null,
            'inquiry_type' => 'teacher',
            'message' => 'Fictional platform inquiry for schema verification only.',
            'status' => 'new',
            'locale' => 'en',
        ];
    }
}
