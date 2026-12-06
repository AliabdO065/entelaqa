<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HttpErrorTest extends TestCase
{
    public function test_inertia_not_found_is_a_valid_page_instead_of_the_development_modal(): void
    {
        $version = app(HandleInertiaRequests::class)->version(Request::create('/not-a-teacher'));
        $this->get('/not-a-teacher', ['X-Inertia' => 'true', 'X-Inertia-Version' => $version ?? '', 'Accept' => 'text/html'])
            ->assertNotFound()->assertHeader('X-Inertia', 'true')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertJsonPath('component', 'HttpError')->assertJsonPath('props.status', 404)
            ->assertJsonMissingPath('props.exception')->assertJsonMissingPath('props.auth');
    }

    public function test_direct_error_page_uses_the_saved_language_and_correct_http_status(): void
    {
        $this->withUnencryptedCookie('athar_locale', 'en')->get('/not-a-teacher', ['Accept' => 'text/html'])
            ->assertNotFound()->assertSee('lang="en" dir="ltr"', false)
            ->assertInertia(fn (Assert $page) => $page->component('HttpError')->where('locale', 'en')->where('status', 404));
    }

    public function test_json_errors_keep_their_json_contract(): void
    {
        $this->getJson('/not-a-teacher')->assertNotFound()->assertHeaderMissing('X-Inertia')->assertJsonMissingPath('component');
    }
}
