<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class CommunityPollOption extends TenantModel
{
    public function votes(): HasMany
    {
        return $this->hasMany(CommunityPollVote::class, 'poll_option_id');
    }
}
