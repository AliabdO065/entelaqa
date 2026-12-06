<?php

namespace App\Policies;

use App\Enums\AccountRole;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\User;
use App\Support\InstructorAccess;
use Illuminate\Auth\Access\Response;

class AssessmentPolicy
{
    public function manage(User|PlatformAdmin $actor, Assessment $assessment): bool
    {
        return app(AcademicPolicy::class)->manage($actor, Tenant::withTrashed()->findOrFail($assessment->tenant_id)) && InstructorAccess::permits($actor, $assessment);
    }

    public function view(User|PlatformAdmin $actor, Assessment $assessment): Response
    {
        if ($this->manage($actor, $assessment)) {
            return Response::allow();
        }
        $allowed = $actor instanceof User && $actor->role === AccountRole::Student
            && app(AcademicPolicy::class)->inspect($actor, Tenant::withTrashed()->findOrFail($assessment->tenant_id))
            && $assessment->published_at?->lte(now()) && ! $assessment->trashed()
            && ! in_array($assessment->status->value, ['draft', 'archived'], true)
            && $assessment->recipients()->forTenant($assessment->tenant_id)->whereNull('revoked_at')
                ->whereHas('studentProfile', fn ($q) => $q->where('user_id', $actor->id))->exists();

        return $allowed ? Response::allow() : Response::denyAsNotFound();
    }

    public function attempt(User|PlatformAdmin $actor, Assessment $assessment, AssessmentAttempt $attempt): Response
    {
        $allowed = $attempt->tenant_id === $assessment->tenant_id && $attempt->assessment_id === $assessment->id
            && ($this->manage($actor, $assessment) || ($this->view($actor, $assessment)->allowed()
                && $attempt->studentProfile->user_id === $actor->id));

        return $allowed ? Response::allow() : Response::denyAsNotFound();
    }
}
