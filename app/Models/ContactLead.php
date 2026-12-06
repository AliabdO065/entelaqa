<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;

class ContactLead extends TenantModel
{
    use SoftDeletes;

    protected $guarded = ['id', 'tenant_id'];

    protected $hidden = ['mobile', 'email', 'message', 'private_notes'];

    protected function casts(): array
    {
        return [
            'closed_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'private_notes' => 'encrypted', 'revision' => 'integer',
        ];
    }
}
