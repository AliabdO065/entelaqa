<?php

namespace App\Models;

class CommunityPollVote extends TenantModel
{
    protected function casts(): array
    {
        return ['revision' => 'integer', 'poll_option_id' => 'integer'];
    }
}
