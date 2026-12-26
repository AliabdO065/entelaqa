<?php

namespace App\Http\Controllers;

use App\Models\Portfolio;
use App\Support\InquiryTokens;
use App\Support\PublicPortfolio;
use App\Support\PublicSite;
use App\Support\PublicTeacherCatalog;
use App\Support\WorkspaceModules;
use Inertia\Inertia;
use Inertia\Response;

class FrontendController
{
    public function publicPage(string $teacherSlug)
    {
        // Existing workspace names and aliases keep priority, including unpublished reservations.
        if (app(PublicTeacherCatalog::class)->reserved($teacherSlug)) {
            return $this->teacherPage($teacherSlug);
        }

        return app(PortfolioController::class)->show($teacherSlug, app(PublicPortfolio::class));
    }

    public function marketing(): Response
    {
        $slug = config('marketing.featured_teacher');
        $teacher = is_string($slug) ? app(PublicTeacherCatalog::class)->teacher($slug) : null;

        $site = app(PublicSite::class)->data();
        app(PublicSite::class)->seo($site, '/');

        return Inertia::render('Marketing', ['demoEnabled' => $this->demoEnabled(), 'teacher' => $teacher, 'site' => $site,
            'contactToken' => app(InquiryTokens::class)->issue(null)]);
    }

    public function teacherPage(string $teacherSlug): \Symfony\Component\HttpFoundation\Response|Response
    {
        $teacher = app(PublicTeacherCatalog::class)->teacher($teacherSlug);
        abort_unless($teacher, 404);
        if ($teacher['slug'] !== $teacherSlug) {
            return redirect('/'.$teacher['slug'], 301)->header('Cache-Control', 'private, no-store');
        }

        $tenant = request()->attributes->get('publicTenant');
        abort_if($tenant && ! WorkspaceModules::allows($tenant, 'library'), 404);
        $portfolio = $tenant ? Portfolio::forTenant($tenant)->where('user_id', $tenant->owner?->id)->where('published', true)->with('user')->first() : null;
        app(PublicSite::class)->seo($teacher, '/'.$teacher['slug']);

        return Inertia::render('TeacherPublic', ['teacher' => $teacher, 'site' => app(PublicSite::class)->data(),
            'portfolio' => $portfolio && app(PublicPortfolio::class)->resolve($portfolio->handle) ? app(PublicPortfolio::class)->data($portfolio) : null,
            'contactToken' => app(InquiryTokens::class)->issue($tenant?->id)]);
    }

    public function dashboard(string $section = 'overview'): Response
    {
        $this->requireDemo();
        abort_unless(in_array($section, ['overview', 'students', 'groups', 'schedule', 'exams', 'tasks', 'grades', 'attendance'], true), 404);

        return Inertia::render('Dashboard', ['section' => $section]);
    }

    public function student(): Response
    {
        $this->requireDemo();

        return Inertia::render('Student');
    }

    public function admin(string $section = 'overview'): Response
    {
        $this->requireDemo();
        abort_unless(in_array($section, ['overview', 'teachers', 'students', 'activity'], true), 404);

        return Inertia::render('Admin', ['section' => $section]);
    }

    public function studentProfile(string $studentId): Response
    {
        $this->requireDemo();
        $admin = request()->routeIs('demo.admin.student');
        // Fixture allowlists describe previews only; these are not production authorization.
        $ids = $admin ? range(1, 12) : range(1, 8);
        abort_unless(in_array($studentId, array_map(fn (int $id): string => str_pad((string) $id, 2, '0', STR_PAD_LEFT), $ids), true), 404);

        return Inertia::render('StudentProfile', ['studentId' => $studentId, 'role' => $admin ? 'admin' : 'teacher']);
    }

    public function ownProfile(): Response
    {
        $this->requireDemo();

        return Inertia::render('StudentProfile', ['studentId' => '01', 'role' => 'student']);
    }

    public function exam(string $mode): Response
    {
        $this->requireDemo();
        abort_unless(in_array($mode, ['builder', 'take'], true), 404);

        return Inertia::render($mode === 'builder' ? 'ExamBuilder' : 'ExamTaking');
    }

    public function states(string $state = 'ready'): Response
    {
        $this->requireDemo();
        abort_unless(in_array($state, ['ready', 'empty', 'loading', 'error', 'forbidden'], true), 404);

        return Inertia::render('States', ['initialState' => $state]);
    }

    public function components(): Response
    {
        $this->requireDemo();

        return Inertia::render('Components');
    }

    private function demoEnabled(): bool
    {
        return app()->environment(['local', 'testing']) && config('frontend.demo_enabled');
    }

    private function requireDemo(): void
    {
        abort_unless($this->demoEnabled(), 404);
        // No real accounts, records, permissions or tenant routes are exposed by this preview.
    }
}
