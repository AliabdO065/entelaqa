<?php

namespace App\Http\Middleware;

use App\Enums\AccountRole;
use App\Models\Tenant;
use App\Models\User;
use App\Support\AcademicStructure;
use App\Support\StudyTools;
use App\Support\TenantContext;
use App\Support\WorkspaceBrand;
use App\Support\WorkspaceModules;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('tenant.*', 'admin.*')) {
            Inertia::encryptHistory();
        }
        $response = parent::handle($request, $next);
        if ($request->is('demo/*') || $request->routeIs('tenant.*', 'admin.*')) {
            $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            $response->headers->set('Referrer-Policy', 'same-origin');
            $response->headers->set('X-Content-Type-Options', 'nosniff');
        }

        return $response;
    }

    public function share(Request $request): array
    {
        $locale = in_array($request->cookie('athar_locale'), ['ar', 'en'], true)
            ? $request->cookie('athar_locale') : 'ar';
        app()->setLocale($locale);

        return [...parent::share($request), 'locale' => $locale, 'academicTerms' => function () use ($request) {
            // Workspace-specific names for the academic layers (levels, programs, classes...) override the shared translations.
            $tenant = $request->routeIs('tenant.*') ? app(TenantContext::class)->get() : $request->route('adminTenant');

            // Since 2026-12-26 a NULL structure means empty (no optional layer), so the layer flags are always shared.
            return $tenant instanceof Tenant ? ['names' => AcademicStructure::overrides($tenant), 'layers' => array_map(fn ($layer) => $layer['on'], AcademicStructure::for($tenant)['layers'])] : null;
        }, 'workspaceBrand' => function () use ($request) {
            if ($request->routeIs('tenant.*')) {
                return app(WorkspaceBrand::class)->data(app(TenantContext::class)->get());
            }
            if ($request->routeIs('teacher.public') && ($tenant = $request->attributes->get('publicTenant'))) {
                return app(WorkspaceBrand::class)->data($tenant);
            }

            return null;
        }, 'accountViewer' => function () use ($request) {
            $middleware = $request->route()?->gatherMiddleware() ?? [];
            if (! in_array('identity:tenant', $middleware, true) && ! in_array('identity:admin', $middleware, true)) {
                return null;
            }
            $actor = $request->user();
            if (! $actor || ($actor instanceof User && $actor->tenant_id !== app(TenantContext::class)->get()->id)) {
                return null;
            }

            return ['name' => ['ar' => $actor->name_ar, 'en' => $actor->name_en]];
        }, 'workspaceFeatures' => fn () => $request->routeIs('tenant.*') ? ['team' => (bool) app(TenantContext::class)->get()->team_enabled, 'community' => (bool) app(TenantContext::class)->get()->community_enabled, 'study' => StudyTools::enabled(app(TenantContext::class)->get()), 'modules' => WorkspaceModules::enabled(app(TenantContext::class)->get())] : null, 'workspaceRole' => fn () => $request->routeIs('tenant.*') && $request->user() instanceof User ? $request->user()->role->value : null, 'studentViewer' => function () use ($request) {
            $actor = $request->user();
            if (! $request->routeIs('tenant.*') || ! in_array('identity:tenant', $request->route()->gatherMiddleware(), true) || ! $actor instanceof User || $actor->role !== AccountRole::Student) {
                return null;
            }
            $tenant = app(TenantContext::class)->get();
            if ($actor->tenant_id !== $tenant->id) {
                return null;
            }
            $student = $actor->studentProfile()->forTenant($tenant)->first(['id', 'slug', 'photo_path']);

            return $student ? ['name' => ['ar' => $actor->name_ar, 'en' => $actor->name_en],
                'avatar_url' => $student->photo_path ? '/'.$tenant->slug.'/'.$student->slug.'/photo' : null] : null;
        }];
    }
}
