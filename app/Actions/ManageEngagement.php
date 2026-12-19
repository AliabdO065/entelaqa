<?php

namespace App\Actions;

use App\Models\ActivityLog;
use App\Models\CommunityChallengeSubmission;
use App\Models\CommunityPost;
use App\Models\PlatformAdmin;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ManageEngagement
{
    public function run(User|PlatformAdmin $actor, CommunityPost $post, string $operation, array $data, ?CommunityChallengeSubmission $submission = null): void
    {
        DB::transaction(function () use ($actor, $post, $operation, $data, $submission): void {
            $staff = $operation === 'review';
            $tenantQuery = Tenant::withTrashed()->whereKey($post->tenant_id);
            $tenant = ($staff ? $tenantQuery->lockForUpdate() : $tenantQuery->sharedLock())->firstOrFail();
            abort_unless($actor instanceof PlatformAdmin || $tenant->community_enabled, 403);
            $postQuery = CommunityPost::forTenant($tenant)->whereKey($post->id);
            $post = ($staff ? $postQuery->lockForUpdate() : $postQuery->sharedLock())->firstOrFail();
            $student = ! $staff && $actor instanceof User ? StudentProfile::forTenant($tenant)->where('user_id', $actor->id)->lockForUpdate()->firstOrFail() : null;
            $actor = $actor->fresh();
            Gate::forUser($actor)->authorize(match ($operation) {
                'vote' => 'vote','submit' => 'submitChallenge',default => 'manage'
            }, $post);
            if ($staff) {
                $this->ensure($post->kind === 'challenge' && $post->status === 'published');
                $row = $post->submissions()->forTenant($tenant)->whereKey($submission?->id)->lockForUpdate()->firstOrFail();
                abort_if($row->revision !== (int) $data['expected_revision'], 409, __('community.conflict'));
                $row->forceFill(['status' => $data['status'], 'feedback' => $data['feedback'] ?? null, 'reviewed_at' => now(), 'revision' => $row->revision + 1])->save();
            } else {
                $this->ensure($post->starts_at?->lte(now()) && $post->closes_at?->gt(now()));
                if ($operation === 'vote') {
                    $option = $post->pollOptions()->forTenant($tenant)->whereKey($data['poll_option_id'])->firstOrFail();
                    $row = $post->votes()->forTenant($tenant)->firstOrNew(['student_profile_id' => $student->id]);
                    if ($row->exists && $row->poll_option_id === $option->id) {
                        return;
                    }
                    abort_if((int) $data['expected_revision'] !== ($row->exists ? $row->revision : 0), 409, __('community.conflict'));
                    $row->forceFill(['tenant_id' => $tenant->id, 'community_post_id' => $post->id, 'poll_option_id' => $option->id, 'revision' => $row->exists ? $row->revision + 1 : 1])->save();
                } else {
                    $this->ensure((bool) ($data['confirmed'] ?? false));
                    $answer = trim($data['answer_text']);
                    $this->ensure($answer !== '');
                    $row = $post->submissions()->forTenant($tenant)->firstOrNew(['student_profile_id' => $student->id]);
                    if ($row->exists && $row->answer_text === $answer) {
                        return;
                    }
                    $this->ensure(! $row->exists);
                    abort_if((int) $data['expected_revision'] !== 0, 409, __('community.conflict'));
                    $row->forceFill(['tenant_id' => $tenant->id, 'community_post_id' => $post->id, 'answer_text' => $answer, 'status' => 'submitted', 'revision' => 1])->save();
                }
            }
            (new ActivityLog)->forceFill(['tenant_id' => $tenant->id, 'actor_user_id' => $actor instanceof User ? $actor->id : null, 'actor_admin_id' => $actor instanceof PlatformAdmin ? $actor->id : null,
                'action' => 'community.'.$operation, 'subject_type' => 'community_post', 'subject_id' => $post->id, 'occurred_at' => now()])->save();
        });
    }

    private function ensure(bool $condition): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['community' => __('community.closed')]);
        }
    }
}
