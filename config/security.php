<?php

return [
    'noindex' => env('SITE_NOINDEX', false),
    // May also be explicitly enabled on a testing preview to exercise the production policy.
    'csp' => env('SECURITY_CSP_ENABLED', env('APP_ENV', 'production') === 'production'),
];
