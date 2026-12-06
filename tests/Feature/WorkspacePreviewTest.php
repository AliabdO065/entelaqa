<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WorkspacePreviewTest extends TestCase
{
    private const PATHS = [
        '/demo/admin', '/demo/admin/teachers', '/demo/admin/students', '/demo/admin/activity',
        '/demo/dashboard/attendance', '/demo/dashboard/groups', '/demo/dashboard/schedule',
        '/demo/dashboard/exams', '/demo/dashboard/grades', '/demo/dashboard/tasks',
        '/demo/admin/students/12', '/demo/dashboard/students/01', '/demo/student/profile',
        '/demo/exams/builder', '/demo/exams/take', '/demo/states/forbidden',
    ];

    public function test_workspace_previews_are_read_only_and_non_cacheable(): void
    {
        foreach (self::PATHS as $path) {
            $response = $this->get($path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->post($path, [])->assertStatus(405);
        }
        $this->get('/demo/admin')->assertInertia(fn (Assert $page) => $page->component('Admin')->where('section', 'overview')->missing('auth'));
        $this->get('/demo/student/profile')->assertInertia(fn (Assert $page) => $page->component('StudentProfile')->where('studentId', '01')->where('role', 'student')->missing('password'));
        $this->get('/demo/exams/take')->assertInertia(fn (Assert $page) => $page->component('ExamTaking')->missing('answerKey')->missing('answers'));
    }

    public function test_every_new_preview_fails_closed_outside_local_demo(): void
    {
        config(['frontend.demo_enabled' => false]);
        foreach (self::PATHS as $path) {
            $this->get($path)->assertNotFound();
        }
        config(['frontend.demo_enabled' => true]);
        $this->app->instance('env', 'production');
        foreach (self::PATHS as $path) {
            $this->get($path)->assertNotFound();
        }
    }

    public function test_fixture_identifiers_and_preview_modes_are_allowlisted(): void
    {
        foreach (['/demo/admin/unknown', '/demo/admin/students/13', '/demo/dashboard/students/09', '/demo/dashboard/students/1', '/demo/student/profile/02', '/demo/exams/grade', '/demo/states/granted'] as $path) {
            $this->get($path)->assertNotFound();
        }
        $this->get('/demo/admin/students/09')->assertInertia(fn (Assert $page) => $page->where('role', 'admin')->where('studentId', '09'));
    }
}
