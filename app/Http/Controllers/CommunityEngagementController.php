<?php

namespace App\Http\Controllers;

use App\Actions\ManageEngagement;
use App\Http\Requests\EngagementRequest;
use App\Models\StudentProfile;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CommunityEngagementController
{
    public function mutate(EngagementRequest $request, ManageEngagement $action)
    {
        $action->run($request->user(), $request->route('communityPost'), $request->route('engagementOperation'), $request->validated(), $request->route('engagementSubmission'));

        return response()->json(['saved' => true])->header('Cache-Control', 'private, no-store');
    }

    public function answer(Request $request)
    {
        $post = $request->route('communityPost');
        Gate::authorize('submitChallenge', $post);
        $student = StudentProfile::forTenant(app(TenantContext::class)->get())->where('user_id', $request->user()->id)->firstOrFail();
        $row = $post->submissions()->where('student_profile_id', $student->id)->firstOrFail();

        return response()->json(['answer_text' => $row->answer_text])->header('Cache-Control', 'private, no-store');
    }

    public function submissions(Request $request)
    {
        $post = $request->route('communityPost');
        Gate::authorize('participants', $post);
        abort_unless($post->kind === 'challenge', 404);
        $request->validate(['page' => ['nullable', 'integer', 'min:1']]);
        $rows = $post->submissions()->with(['studentProfile.user' => fn ($q) => $q->withTrashed()])->orderByDesc('id')->paginate(20);

        return response()->json(['submissions' => $rows->through(fn ($row) => [
            'id' => $row->id, 'name' => ['ar' => $row->studentProfile->user->name_ar, 'en' => $row->studentProfile->user->name_en],
            'answer_text' => $row->answer_text, 'status' => $row->status, 'feedback' => $row->feedback, 'revision' => $row->revision,
        ])])->header('Cache-Control', 'private, no-store');
    }
}
