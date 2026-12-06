<?php

namespace App\Policies;

use App\Enums\AccountRole;
use App\Models\AssessmentResult;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class AssessmentResultPolicy
{
    public function view(User $user, AssessmentResult $result): Response
    {
        $profile = $result->studentProfile;
        $allowed = (new StudentProfilePolicy)->view($user, $profile)->allowed()
            && $result->assessment !== null
            && (in_array($user->role, [AccountRole::Owner, AccountRole::Instructor], true) || $result->assessment->status->value !== 'archived')
            && (in_array($user->role, [AccountRole::Owner, AccountRole::Instructor], true) || ($result->published_at?->isPast() && $result->assessment?->results_published_at?->isPast()));

        return $allowed ? Response::allow() : Response::denyAsNotFound();
    }
}
