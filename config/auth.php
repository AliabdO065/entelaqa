<?php

use App\Models\PlatformAdmin;
use App\Models\User;

return [
    'defaults' => ['guard' => 'web'],
    'guards' => [
        'web' => ['driver' => 'session', 'provider' => 'users'],
        'admin' => ['driver' => 'session', 'provider' => 'platform_admins'],
    ],
    'providers' => [
        'users' => ['driver' => 'eloquent', 'model' => User::class],
        'platform_admins' => ['driver' => 'eloquent', 'model' => PlatformAdmin::class],
    ],
    // No public reset broker or recovery endpoint is installed.
    'passwords' => [],
    'password_timeout' => 10800,
];
