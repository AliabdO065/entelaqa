<?php

namespace App\Policies;

use App\Models\Portfolio;
use App\Models\Tenant;
use App\Models\User;

class PortfolioPolicy
{
    public function update(User $actor, Portfolio $portfolio): bool
    {
        $tenant = Tenant::find($portfolio->tenant_id);

        return $tenant && $actor->portfolioUserId() === $portfolio->user_id && app(AcademicPolicy::class)->inspect($actor, $tenant)
         && ($actor->role->value === 'owner' || $actor->studentProfile()->exists());
    }
}
