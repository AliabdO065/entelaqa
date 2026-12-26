<?php

namespace App\Support;

use App\Models\Tenant;

/**
 * Module permissions a platform administrator grants per workspace (owner request, 2026-12-26).
 * Each permission bundles related screens. NULL means every module, so existing workspaces keep working.
 */
final class WorkspaceModules
{
    public const MODULES = [
        'finance',      // collections, expenses and assistant salaries
        'assessments',  // exams, grading and grades
        'progress',     // attendance cards, tasks and individual reports
        'library',      // file library, public page and portfolios, inquiries
    ];

    public static function enabled(?Tenant $tenant): array
    {
        if (! $tenant) {
            return [];
        }
        $stored = $tenant->modules;

        return $stored === null ? self::MODULES : array_values(array_intersect(self::MODULES, (array) $stored));
    }

    public static function allows(?Tenant $tenant, string $module): bool
    {
        return in_array($module, self::enabled($tenant), true);
    }

    /** Every module ticked is stored as NULL, the default. */
    public static function normalize(array $modules): ?array
    {
        $clean = array_values(array_intersect(self::MODULES, $modules));

        return count($clean) === count(self::MODULES) ? null : $clean;
    }
}
