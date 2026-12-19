<?php

namespace App\Policies;

use App\Models\CommunityPost;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class CommunityPostPolicy
{
    public function manage(User|PlatformAdmin $actor, CommunityPost $post): bool
    {
        $tenant = Tenant::withTrashed()->findOrFail($post->tenant_id);

        return ($actor instanceof PlatformAdmin || $tenant->community_enabled) && app(AcademicPolicy::class)->manage($actor, $tenant);
    }

    public function view(User|PlatformAdmin $actor, CommunityPost $post): Response
    {
        $tenant = Tenant::withTrashed()->findOrFail($post->tenant_id);
        $allowed = ($actor instanceof PlatformAdmin || $tenant->community_enabled) && app(AcademicPolicy::class)->inspect($actor, $tenant)
            && ($actor instanceof PlatformAdmin || $this->manage($actor, $post) || ($post->status === 'published' && $post->published_at?->lte(now())));

        return $allowed ? Response::allow() : Response::denyAsNotFound();
    }

    public function respond(User|PlatformAdmin $actor, CommunityPost $post): bool
    {
        return $actor instanceof User && $actor->role->value === 'student' && $this->view($actor, $post)->allowed()
            && $post->kind === 'activity' && $post->status === 'published';
    }

    public function participants(User|PlatformAdmin $actor, CommunityPost $post): bool
    {
        return $this->view($actor, $post)->allowed() && ($actor instanceof PlatformAdmin || $actor->role->value === 'owner');
    }

    public function vote(User|PlatformAdmin $actor, CommunityPost $post): bool
    {
        return $this->engage($actor, $post, 'poll');
    }

    public function submitChallenge(User|PlatformAdmin $actor, CommunityPost $post): bool
    {
        return $this->engage($actor, $post, 'challenge');
    }

    private function engage(User|PlatformAdmin $actor, CommunityPost $post, string $kind): bool
    {
        return $actor instanceof User && $actor->role->value === 'student' && $post->kind === $kind && $post->status === 'published' && $this->view($actor, $post)->allowed();
    }
}
