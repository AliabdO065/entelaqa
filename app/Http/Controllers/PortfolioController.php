<?php

namespace App\Http\Controllers;

use App\Actions\SavePortfolio;
use App\Http\Requests\PortfolioRequest;
use App\Models\Portfolio;
use App\Models\Tenant;
use App\Support\PortfolioWorkspaceSettings;
use App\Support\PublicPortfolio;
use App\Support\PublicSite;
use App\Support\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class PortfolioController
{
    public function edit(Request $request)
    {
        $tenant = app(TenantContext::class)->get();
        $actor = $request->user();
        $row = Portfolio::forTenant($tenant)->where('user_id', $actor->portfolioUserId())->first();
        Gate::authorize('update', $row ?? (new Portfolio)->forceFill(['tenant_id' => $tenant->id, 'user_id' => $actor->portfolioUserId()]));
        $profileUser = $actor->workspace_delegate ? $tenant->owner : $actor;
        $handle = Str::slug($profileUser->username);
        if (strlen($handle) < 3) {
            $handle = 'creator-'.Str::lower(Str::random(8));
        }
        if (! $row && DB::table('portfolio_handles')->where('handle', $handle)->exists()) {
            $handle = substr($handle, 0, 30).'-'.Str::lower(Str::random(6));
        }
        $data = $row ? $row->only(['handle', 'name_ar', 'name_en', 'headline_ar', 'headline_en', 'bio_ar', 'bio_en', 'skills', 'services', 'brand_mode', 'brand_label', 'published', 'revision']) : [
            'handle' => substr($handle, 0, 40), 'name_ar' => $profileUser->name_ar, 'name_en' => $profileUser->name_en, 'headline_ar' => '', 'headline_en' => '', 'bio_ar' => '', 'bio_en' => '', 'skills' => [], 'services' => [], 'brand_mode' => 'text', 'brand_label' => '', 'published' => false, 'revision' => 0];
        // Reflect the existing owner public page without publishing or creating a portfolio on GET.
        if (! $row && $actor->role->value === 'owner') {
            $data['published'] = (bool) ($tenant->published_at && $tenant->published_at->isPast());
            $data['brand_mode'] = $tenant->avatar_path ? 'logo' : 'text';
        }
        $data['interests'] = $row?->interests ?? [];
        $data['brand_label'] = $data['brand_label'] ?? '';
        if (! $row && $actor->role->value === 'owner') {
            foreach (['ar', 'en'] as $language) {
                $data['name_'.$language] = $tenant->{'name_'.$language};
                $data['headline_'.$language] = $tenant->{'headline_'.$language} ?? '';
                $data['bio_'.$language] = $tenant->{'bio_'.$language} ?: ($tenant->{'introduction_'.$language} ?? '');
            }
        }
        $data['team'] = collect($row?->team ?? [])->map(fn ($member, $i) => ['id' => $member['id'], 'name' => $member['name'], 'role' => $member['role'], 'imageUrl' => ! empty($member['image_path']) ? '/'.$tenant->slug.'/portfolio/team/'.$i.'/image?v='.$row->revision : null])->values()->all();

        return Inertia::render('PortfolioSettings', ['portfolio' => $data, 'imageUrl' => $row?->image_path ? '/'.$tenant->slug.'/portfolio/image?v='.$row->revision : ($actor->role->value === 'owner' && $tenant->avatar_path ? '/'.$tenant->slug.'/settings/avatar' : null), 'base' => '/'.$tenant->slug,
            'publicUrl' => $row ? '/'.$row->handle : '/'.$tenant->slug,
            'imageInherited' => ! $row?->image_path && $actor->role->value === 'owner' && (bool) $tenant->avatar_path,
            'workspaceSettings' => $actor->role->value === 'owner' ? PortfolioWorkspaceSettings::data($tenant) : null,
            'management' => ['admin' => false, 'base' => '/'.$tenant->slug, 'name' => ['ar' => $tenant->name_ar, 'en' => $tenant->name_en], 'student_base' => $actor->role->value === 'student' ? '/'.$tenant->slug.'/'.$actor->studentProfile->slug : null]]);
    }

    public function update(PortfolioRequest $request, SavePortfolio $action)
    {
        try {
            $action->run($request->user(), app(TenantContext::class)->get(), $request->validated(), $request->file('image'), $request->file('team_images', []));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['handle' => __('portfolio.handle_taken')]);
        }

        return response()->json(['saved' => true])->header('Cache-Control', 'private, no-store');
    }

    public function show(string $handle, PublicPortfolio $catalog)
    {
        $row = $catalog->resolve($handle);
        abort_unless($row, 404);
        if ($row->handle !== $handle) {
            $prefix = request()->routeIs('portfolio.short') ? '/@' : (request()->routeIs('teacher.public') ? '/' : '/p/');

            return redirect($prefix.$row->handle, 301)->header('Cache-Control', 'private, no-store');
        }
        if ($row->user->role->value === 'owner') {
            $tenant = Tenant::findOrFail($row->tenant_id);

            return app(FrontendController::class)->teacherPage($tenant->slug);
        }

        $data = $catalog->data($row);
        app(PublicSite::class)->seo([...$data, 'avatarUrl' => $data['imageUrl']], $data['path']);

        return Inertia::render('PortfolioPublic', ['portfolio' => $data, 'site' => app(PublicSite::class)->data()])->toResponse(request())->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function image(Request $request, PublicPortfolio $catalog)
    {
        $handle = $request->route('handle');
        if ($handle) {
            $row = $catalog->resolve($handle);
            abort_unless($row && ($request->route('teamIndex') !== null || $row->brand_mode !== 'text'), 404);
        } else {
            $tenant = app(TenantContext::class)->get();
            $row = Portfolio::forTenant($tenant)->where('user_id', $request->user()->portfolioUserId())->firstOrFail();
            Gate::authorize('update', $row);
        }
        $teamIndex = $request->route('teamIndex');
        $path = $teamIndex !== null ? ($row->team[(int) $teamIndex]['image_path'] ?? null) : $row->image_path;
        if ($teamIndex !== null) {
            abort_unless($row->user->role->value === 'owner' && $path && preg_match('#\Aportfolio/'.$row->tenant_id.'/team/[a-zA-Z0-9]+\.(jpg|jpeg|png|webp)\z#', $path), 404);
        }
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'X-Robots-Tag' => 'noindex, nofollow']);
    }
}
