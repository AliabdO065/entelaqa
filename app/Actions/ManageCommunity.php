<?php

namespace App\Actions;

use App\Models\ActivityLog;
use App\Models\CommunityPollOption;
use App\Models\CommunityPost;
use App\Models\PlatformAdmin;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\AcademicPolicy;
use App\Support\CommunityContent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ManageCommunity
{
    public function run(User|PlatformAdmin $actor, Tenant $tenant, string $operation, array $data, ?CommunityPost $post = null): CommunityPost
    {
        if (in_array($operation, ['store', 'update'], true)) {
            $data = CommunityContent::normalize($data);
        }

        return DB::transaction(function () use ($actor, $tenant, $operation, $data, $post): CommunityPost {
            $tenantQuery = Tenant::withTrashed()->whereKey($tenant->id);
            $operation === 'respond' ? $tenantQuery->sharedLock() : $tenantQuery->lockForUpdate();
            $tenant = $tenantQuery->firstOrFail();
            abort_unless($actor instanceof PlatformAdmin || $tenant->community_enabled, 403);
            if ($post) {
                $post = CommunityPost::forTenant($tenant)->whereKey($post->id)->lockForUpdate()->firstOrFail();
            }
            $actor = $actor->fresh();
            if ($operation === 'respond') {
                Gate::forUser($actor)->authorize('respond', $post);
                $this->ensure($post->starts_at?->gt(now()) === true, 'closed');
                $student = StudentProfile::forTenant($tenant)->where('user_id', $actor->id)->firstOrFail();
                $response = $post->responses()->forTenant($tenant)->firstOrNew(['student_profile_id' => $student->id]);
                if ($response->exists && $response->status === $data['status']) {
                    return $post;
                }
                abort_if((int) $data['expected_revision'] !== ($response->exists ? $response->revision : 0), 409, __('community.conflict'));
                if ($data['status'] === 'going' && $post->capacity !== null) {
                    $this->ensure($post->responses()->reserved()->count() < $post->capacity, 'full');
                }
                $response->forceFill(['tenant_id' => $tenant->id, 'community_post_id' => $post->id, 'status' => $data['status'], 'revision' => $response->exists ? $response->revision + 1 : 1])->save();
                $this->audit($actor, $post, 'community.rsvp.'.$data['status']);

                return $post;
            }
            Gate::forUser($actor)->authorize('manage', [AcademicPolicy::class, $tenant]);
            if ($post) {
                Gate::forUser($actor)->authorize('manage', $post);
            }
            abort_if((int) $data['expected_revision'] !== ($post?->revision ?? 0), 409, __('community.conflict'));
            if ($operation === 'archive') {
                $post->forceFill(['status' => 'archived', 'revision' => $post->revision + 1])->save();
            } else {
                $this->ensure($post?->status !== 'archived', 'closed');
                if (in_array($data['kind'], ['poll', 'challenge'], true)) {
                    $closes = CarbonImmutable::parse($data['closes_at']);
                    $this->ensure($closes->gt(now()) && $closes->lte(now()->addDays($data['kind'] === 'challenge' ? 7 : 30)), 'invalid');
                    if ($data['kind'] === 'poll') {
                        $this->ensure(count($data['poll_options']) >= 2 && count($data['poll_options']) <= 6, 'invalid');
                    }
                }
                $this->ensure(! ($post?->published_at && in_array($post->kind, ['poll', 'challenge'], true)), 'immutable');
                if ($post && $post->kind === 'poll') {
                    $this->ensure(! $post->votes()->exists(), 'immutable');
                    $post->pollOptions()->delete();
                }
                if ($post && $post->kind !== $data['kind']) {
                    $this->ensure(! $post->responses()->exists(), 'kind');
                }
                if ($post && $data['kind'] === 'activity' && ($data['capacity'] ?? null) !== null) {
                    $this->ensure($post->responses()->reserved()->count() <= $data['capacity'], 'capacity');
                }
                $new = $post === null;
                $post ??= new CommunityPost;
                $post->forceFill(collect($data)->only(['kind', 'status', 'title_ar', 'title_en', 'body_ar', 'body_en', 'location_ar', 'location_en'])->all());
                $post->forceFill(['tenant_id' => $tenant->id, 'starts_at' => $data['kind'] === 'activity' ? $data['starts_at'] : null,
                    'capacity' => $data['kind'] === 'activity' ? ($data['capacity'] ?? null) : null,
                    'published_at' => $data['status'] === 'published' ? ($post->published_at ?? now()) : null, 'revision' => $new ? 1 : $post->revision + 1]);
                if (in_array($post->kind, ['poll', 'challenge'], true)) {
                    $post->forceFill(['starts_at' => now(), 'closes_at' => $data['closes_at']]);
                } else {
                    $post->closes_at = null;
                }
                if ($new) {
                    $post->forceFill(['created_by_user_id' => $actor instanceof User ? $actor->id : null, 'created_by_admin_id' => $actor instanceof PlatformAdmin ? $actor->id : null]);
                }
                $post->save();
                if ($post->kind === 'poll') {
                    foreach ($data['poll_options'] as $position => $option) {
                        (new CommunityPollOption)->forceFill(['tenant_id' => $tenant->id, 'community_post_id' => $post->id, 'position' => $position + 1, 'label_ar' => $option['label_ar'], 'label_en' => $option['label_en']])->save();
                    }
                }
            }
            $this->audit($actor, $post, 'community.'.$operation);

            return $post;
        });
    }

    private function ensure(bool $condition, string $key): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['community' => __('community.'.$key)]);
        }
    }

    private function audit(User|PlatformAdmin $actor, CommunityPost $post, string $action): void
    {
        (new ActivityLog)->forceFill(['tenant_id' => $post->tenant_id, 'actor_user_id' => $actor instanceof User ? $actor->id : null,
            'actor_admin_id' => $actor instanceof PlatformAdmin ? $actor->id : null, 'action' => $action, 'subject_type' => 'community_post', 'subject_id' => $post->id, 'occurred_at' => now()])->save();
    }
}
