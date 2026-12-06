<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PlatformContactLead extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = ['id'];

    protected $hidden = ['mobile', 'email', 'message', 'private_notes'];

    protected function casts(): array
    {
        return ['closed_at' => 'immutable_datetime', 'expires_at' => 'immutable_datetime', 'private_notes' => 'encrypted', 'revision' => 'integer'];
    }
}
