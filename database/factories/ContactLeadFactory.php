<?php

namespace Database\Factories;

use App\Models\ContactLead;
use App\Models\Tenant;

class ContactLeadFactory extends TenantOwnedFactory
{
    protected $model = ContactLead::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'name' => 'Sample Visitor',
            'mobile' => '+9990000000001',
            'email' => null,
            'inquiry_type' => 'parent',
            'message' => 'Fictional inquiry for schema verification only.',
            'status' => 'new',
            'locale' => 'en',
        ];
    }
}
