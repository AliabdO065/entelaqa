<?php

namespace Database\Seeders;

use App\Actions\InitializeFirstWorkspace;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\TenantSlug;
use App\Support\PhoneNumber;
use Illuminate\Database\Seeder;

class InitialTeacherWorkspaceSeeder extends Seeder
{
    public function run(): void
    {
        if (! config('initial-workspace.enabled')) {
            return;
        }
        $slug = config('marketing.featured_teacher');
        if (Tenant::withTrashed()->where('slug', $slug)->exists() || TenantSlug::where('slug', $slug)->exists()) {
            return;
        }
        $mobile = PhoneNumber::normalize(config('initial-workspace.admin_mobile') ?: config('initial-admin.mobile'));
        $admin = PlatformAdmin::where('mobile', $mobile)->firstOrFail();
        $password = config('initial-workspace.password');
        if (! is_string($password)) {
            throw new \RuntimeException('Supply an independent INITIAL_TEACHER_PASSWORD for initial workspace seeding.');
        }
        app(InitializeFirstWorkspace::class)->handle($admin, $password);
    }
}
