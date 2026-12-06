<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class CommunityPost extends TenantModel
{
    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'closes_at' => 'immutable_datetime', 'published_at' => 'immutable_datetime', 'capacity' => 'integer', 'revision' => 'integer'];
    }

    public function responses(): HasMany
    {
        return $this->hasMany(CommunityResponse::class);
    }

    public function pollOptions(): HasMany
    {
        return $this->hasMany(CommunityPollOption::class);
    }

    public function votes(): HasMany
    {
        return $this->hasMany(CommunityPollVote::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(CommunityChallengeSubmission::class);
    }
}
