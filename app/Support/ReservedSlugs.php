<?php

namespace App\Support;

final class ReservedSlugs
{
    public const ALL = [
        'p', 'portfolio',
        'community', 'finance',
        'academics', 'admin', 'api', 'app', 'assets', 'attendance', 'auth', 'build', 'calendar',
        'change-password', 'confirm-password', 'contact', 'create', 'dashboard', 'demo',
        'edit', 'email', 'exams', 'favicon', 'forgot-password', 'grades', 'groups',
        'health', 'horizon', 'imports', 'inertia', 'lang', 'locale', 'login', 'logout',
        'marketing', 'notifications', 'password', 'preferences', 'privacy', 'profile',
        'qr', 'register', 'registration', 'reset-password', 'resources', 'robots',
        'sanctum', 'schedules', 'sessions', 'settings', 'sitemap', 'storage', 'students', 'study',
        'tasks', 'teachers', 'telescope', 'tenants', 'terms', 'two-factor', 'up',
        'user', 'users', 'verify-email', 'vendor', 'welcome', 'well-known',
    ];

    public static function valid(string $slug): bool
    {
        return strlen($slug) >= 3 && strlen($slug) <= 64
            && preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug) === 1
            && ! in_array($slug, self::ALL, true);
    }
}
