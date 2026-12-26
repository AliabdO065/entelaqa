<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\IdentitySession;
use App\Http\Middleware\RequireWorkspaceModule;
use App\Http\Middleware\ScopedThrottleRequests;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->encryptCookies(except: ['athar_locale', 'athar_appearance']);
        $middleware->web(append: [HandleInertiaRequests::class]);
        $middleware->alias(['identity' => IdentitySession::class, 'throttle' => ScopedThrottleRequests::class, 'module' => RequireWorkspaceModule::class]);
        $middleware->prependToPriorityList(SubstituteBindings::class, IdentitySession::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // QueryException messages interpolate bindings, including private answers and contact fields.
        $exceptions->report(function (QueryException $exception): bool {
            Log::error('Database operation failed.', ['sql_state' => preg_match('/\A[A-Z0-9]{5}\z/', (string) ($exception->errorInfo[0] ?? '')) ? $exception->errorInfo[0] : 'HY000',
                'query_fingerprint' => hash('sha256', $exception->getSql())]);

            return false;
        });
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            SecurityHeaders::apply($response, $request);
            if (! $request->isMethod('GET') || ! in_array($response->getStatusCode(), [403, 404], true)
                || (! $request->header('X-Inertia') && ! str_contains($request->header('Accept', ''), 'text/html'))) {
                return $response;
            }
            $locale = in_array($request->cookie('athar_locale'), ['ar', 'en'], true) ? $request->cookie('athar_locale') : 'ar';
            app()->setLocale($locale);
            $page = Inertia::render('HttpError', ['status' => $response->getStatusCode(), 'locale' => $locale])
                ->toResponse($request)->setStatusCode($response->getStatusCode());
            $page->headers->set('Cache-Control', 'private, no-store, max-age=0');
            $page->headers->set('X-Robots-Tag', 'noindex, nofollow');

            return SecurityHeaders::apply($page, $request);
        });
    })->create();
