<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FrontendTest extends TestCase
{
    public function test_marketing_and_demo_pages_render_without_a_database(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Marketing')->where('demoEnabled', true));
        $this->get('/demo/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Dashboard')->where('section', 'overview')->missing('auth'));
        $this->get('/demo/student')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Student')->missing('auth'));
        $this->get('/demo/components')->assertOk();
    }

    public function test_demo_routes_fail_closed_when_disabled(): void
    {
        config(['frontend.demo_enabled' => false]);
        foreach (['/demo/dashboard', '/demo/dashboard/students', '/demo/student', '/demo/components'] as $path) {
            $this->get($path)->assertNotFound();
        }
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('demoEnabled', false));
    }

    public function test_production_never_exposes_demo_even_if_flag_is_enabled(): void
    {
        $this->app->instance('env', 'production');
        config(['frontend.demo_enabled' => true]);
        $this->get('/demo/dashboard')->assertNotFound();
        $this->get('/demo/student')->assertNotFound();
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('demoEnabled', false));
    }

    public function test_locale_is_allowlisted_and_applied_to_initial_document(): void
    {
        $this->get('/')->assertSee('lang="ar" dir="rtl"', false);
        $this->withUnencryptedCookie('athar_locale', 'en')->get('/')->assertSee('lang="en" dir="ltr"', false);
        $this->withUnencryptedCookie('athar_locale', 'xx')->get('/')->assertInertia(fn (Assert $page) => $page->where('locale', 'ar'));
    }

    public function test_preview_remains_get_only_and_has_no_public_registration(): void
    {
        foreach (['/register', '/forgot-password', '/demo/dashboard/unknown'] as $path) {
            $this->get($path)->assertNotFound();
        }
        $this->post('/register', [])->assertNotFound();
        $this->post('/demo/student', [])->assertStatus(405);
    }
}
