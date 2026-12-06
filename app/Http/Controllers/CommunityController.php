<?php

namespace App\Http\Controllers;

use App\Actions\ManageCommunity;
use App\Http\Requests\CommunityRequest;
use App\Models\CommunityPost;
use App\Models\PlatformAdmin;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Policies\AcademicPolicy;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class CommunityController
{
    private function tenant(Request $request): Tenant
    {
        return $request->route('adminTenant') ?? app(TenantContext::class)->get();
    }

    public function index(Request $request)
    {
        $tenant = $this->tenant($request);
        Gate::authorize('inspect', [AcademicPolicy::class, $tenant]);
        $staff = $request->user() instanceof PlatformAdmin || $request->user()->role->value === 'owner';
        $filters = $request->validate(['kind' => ['nullable', 'in:announcement,activity,poll,challenge'], 'status' => [$staff ? 'nullable' : 'prohibited', 'in:draft,published,archived'], 'page' => ['nullable', 'integer', 'min:1']]);
        $student = ! $staff ? StudentProfile::forTenant($tenant)->where('user_id', $request->user()->id)->firstOrFail() : null;
        $query = CommunityPost::forTenant($tenant)->withCount(['responses as going_count' => fn ($q) => $q->reserved()]);
        $query->with(['pollOptions' => fn ($q) => $q->orderBy('position')->withCount('votes')]);
        if ($staff) {
            $query->withCount('submissions');
        }
        if ($student) {
            $query->with(['votes' => fn ($q) => $q->where('student_profile_id', $student->id), 'submissions' => fn ($q) => $q->where('student_profile_id', $student->id)->select(['id', 'community_post_id', 'status', 'feedback', 'revision', 'reviewed_at', 'created_at'])]);
        }
        if ($student) {
            $query->where('status', 'published')->where('published_at', '<=', now())->with(['responses' => fn ($q) => $q->forTenant($tenant)->where('student_profile_id', $student->id)]);
        } elseif (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        } else {
            $query->where('status', '!=', 'archived');
        }
        if ($kind = $filters['kind'] ?? null) {
            $query->where('kind', $kind);
        }
        $base = $request->routeIs('admin.*') ? '/admin/tenants/'.$tenant->id : '/'.$tenant->slug;

        return Inertia::render('Community', ['posts' => $query->orderByDesc('id')->paginate(12)->withQueryString()->through(fn ($post) => [
            'id' => $post->id, 'kind' => $post->kind, 'status' => $post->status, 'revision' => $post->revision,
            'title' => ['ar' => $post->title_ar, 'en' => $post->title_en], 'body' => ['ar' => $post->body_ar, 'en' => $post->body_en],
            'location' => ['ar' => $post->location_ar ?? '', 'en' => $post->location_en ?? ''], 'starts_at' => $post->starts_at?->toIso8601String(),
            'capacity' => $post->capacity, 'going_count' => $post->going_count, 'updated_at' => $post->updated_at->toIso8601String(),
            ...$this->engagement($post, $staff),
            'response' => $student && $post->responses->first() ? $post->responses->first()->only(['status', 'revision']) : null]),
            'staff' => $staff, 'canManage' => Gate::allows('manage', [AcademicPolicy::class, $tenant]), 'base' => $base, 'filters' => $filters, 'timezone' => $tenant->timezone,
            'contact' => ['mobile' => $tenant->public_contact_phone, 'email' => $tenant->public_contact_email],
            'management' => ['admin' => $request->routeIs('admin.*'), 'base' => $request->routeIs('admin.*') ? '/admin' : '/'.$tenant->slug,
                'student_base' => $student ? '/'.$tenant->slug.'/'.$student->slug : null, 'name' => ['ar' => $tenant->name_ar, 'en' => $tenant->name_en]]]);
    }

    private function engagement(CommunityPost $post, bool $staff): array
    {
        $vote = ! $staff ? $post->votes->first() : null;
        $visible = $staff || $vote || $post->closes_at?->lte(now());

        return ['closes_at' => $post->closes_at?->toIso8601String(),
            'poll' => $post->kind === 'poll' ? ['results_visible' => (bool) $visible, 'vote' => $vote?->only(['poll_option_id', 'revision']),
                'options' => $post->pollOptions->map(fn ($option) => ['id' => $option->id, 'label' => ['ar' => $option->label_ar, 'en' => $option->label_en], 'count' => $visible ? $option->votes_count : null])->all()] : null,
            'challenge' => $post->kind === 'challenge' ? ['submission' => ! $staff ? $post->submissions->first()?->only(['status', 'feedback', 'revision', 'reviewed_at', 'created_at']) : null, 'submission_count' => $staff ? $post->submissions_count : null] : null];
    }

    public function mutate(CommunityRequest $request, ManageCommunity $action)
    {
        $action->run($request->user(), $this->tenant($request), $request->route('communityOperation'), $request->validated(), $request->route('communityPost'));

        return response()->json(['saved' => true])->header('Cache-Control', 'private, no-store');
    }

    public function participants(Request $request)
    {
        $post = $request->route('communityPost');
        Gate::authorize('participants', $post);
        $request->validate(['page' => ['nullable', 'integer', 'min:1']]);
        $rows = $post->responses()->forTenant($this->tenant($request))->with(['studentProfile' => fn ($q) => $q->withTrashed()->with(['user' => fn ($u) => $u->withTrashed()])])->orderByDesc('id')->paginate(20);

        return response()->json(['participants' => $rows->through(fn ($response) => [
            'id' => $response->id, 'name' => ['ar' => $response->studentProfile->user->name_ar, 'en' => $response->studentProfile->user->name_en],
            'status' => $response->status, 'updated_at' => $response->updated_at->toIso8601String(),
            'inactive' => $response->studentProfile->trashed() || $response->studentProfile->user->trashed() || $response->studentProfile->user->status->value !== 'active'])])->header('Cache-Control', 'private, no-store');
    }
}
