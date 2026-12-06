<?php

namespace Tests\Feature;

use App\Support\ReservedSlugs;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicMarketingTest extends TestCase
{
    public function test_public_teacher_renders_only_allowlisted_public_content(): void
    {
        config(['marketing.teachers.physics-studio.password' => 'must-not-serialize']);
        config(['marketing.teachers.physics-studio.courses.0.answer_key' => 'must-not-serialize']);
        $this->get('/physics-studio')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('teacher.slug', 'physics-studio')
            ->where('teacher.displayName.en', 'The Physics Studio')
            ->where('teacher.experience', null)
            ->missing('teacher.password')->missing('teacher.courses.0.answer_key')->missing('auth'));
    }

    public function test_template_is_data_driven_and_contains_no_invented_personal_name(): void
    {
        config(['marketing.teachers.physics-studio.displayName.en' => 'Configured learning space']);
        $this->get('/physics-studio')->assertInertia(fn (Assert $page) => $page
            ->component('TeacherPublic')->where('teacher.displayName.en', 'Configured learning space'));
        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('teacher.displayName.en', 'Configured learning space')->where('teacher.isTemplate', true));
    }

    public function test_unknown_reserved_malformed_and_archived_workspaces_cannot_render(): void
    {
        foreach (['missing-teacher', 'register', 'demo', 'Physics-Studio', 'a--b', str_repeat('a', 65)] as $slug) {
            $this->get('/'.$slug)->assertNotFound();
        }
        config(['marketing.teachers.admin' => config('marketing.teachers.physics-studio')]);
        $this->get('/admin')->assertRedirect('/admin/login');
        config(['marketing.teachers.physics-studio.active' => false]);
        $this->get('/physics-studio')->assertNotFound();
    }

    public function test_unpublished_public_page_is_hidden(): void
    {
        config(['marketing.teachers.physics-studio.published' => false]);
        $this->get('/physics-studio')->assertNotFound();
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('teacher', null));
    }

    public function test_contact_requires_validated_fields_and_public_registration_remains_disabled(): void
    {
        $this->postJson('/contact')->assertUnprocessable();
        $this->postJson('/physics-studio/contact')->assertUnprocessable();
        $this->post('/register')->assertNotFound();
        $this->get('/physics-studio/register')->assertNotFound();
    }

    public function test_slug_rules_match_system_names_and_canonical_syntax(): void
    {
        foreach (ReservedSlugs::ALL as $slug) {
            $this->assertFalse(ReservedSlugs::valid($slug));
        }
        $this->assertTrue(ReservedSlugs::valid('physics-studio'));
        foreach (['ab', '-foo', 'foo-', 'foo--bar', 'a/b', 'foo.bar', 'FOO', str_repeat('x', 65)] as $slug) {
            $this->assertFalse(ReservedSlugs::valid($slug));
        }
    }
}
