<?php

namespace Tests\Feature;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ProductionSafetyTest extends TestCase
{
    public function test_trial_noindex_is_explicit_and_does_not_change_normal_public_pages(): void
    {
        config(['security.noindex' => true]);
        $this->get('/')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        config(['security.noindex' => false]);
        $this->get('/')->assertOk()->assertHeaderMissing('X-Robots-Tag');
    }

    public function test_private_storage_has_no_generic_download_route(): void
    {
        $this->assertFalse(Route::has('storage.local'));
        $this->get('/storage/student-photos/private-file.png')->assertNotFound();
    }

    public function test_security_headers_cover_public_and_error_responses_without_disabling_camera(): void
    {
        config(['security.csp' => true]);
        $this->get('/')->assertOk()->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(), payment=()');
        $csp = $this->get('/')->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("script-src 'self'", $csp);
        $this->assertStringContainsString("worker-src 'self' blob:", $csp);
        $this->assertStringNotContainsString('unsafe-eval', $csp);
        $this->get('/this-unknown-workspace')->assertNotFound()->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_hsts_is_limited_to_secure_production_responses_and_demos_stay_closed(): void
    {
        $this->get('/')->assertHeaderMissing('Strict-Transport-Security');
        $this->app['env'] = 'production';
        config(['frontend.demo_enabled' => true]);
        $this->get('https://localhost/')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
        $this->get('/demo/admin')->assertNotFound();
    }

    public function test_database_exception_logs_never_contain_sql_bindings_or_driver_messages(): void
    {
        Log::spy();
        $private = 'Private learner answer +201012345678';
        $driver = new \PDOException('Driver echoed '.$private);
        $driver->errorInfo = ['23000', 1062, 'Sensitive driver detail '.$private];
        $exception = new QueryException('mysql', 'insert into attempt_answers (answer_text) values (?)', [$private], $driver);
        $this->app->make(ExceptionHandler::class)->report($exception);
        Log::shouldHaveReceived('error')->once()->withArgs(fn ($message, $context) => $message === 'Database operation failed.'
            && $context['sql_state'] === '23000' && strlen($context['query_fingerprint']) === 64
            && ! str_contains(json_encode([$message, $context]), $private) && ! array_key_exists('exception', $context));
    }

    public function test_preflight_refuses_testing_configuration_and_does_not_print_credentials(): void
    {
        $this->artisan('app:check-production')->expectsOutputToContain('FAIL Production environment')
            ->expectsOutputToContain('FAIL Independent secret application key')->assertExitCode(1);
    }
}
