<?php

namespace App\Actions;

use App\Enums\AccountStatus;
use App\Models\ActivityLog;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\TenantSlug;
use App\Models\User;
use App\Rules\PasswordBytes;
use App\Support\ReservedSlugs;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/** Explicit operator bootstrap, never a registration endpoint or implicit login side effect. */
class InitializeFirstWorkspace
{
    public function handle(PlatformAdmin $admin, #[\SensitiveParameter] string $password): Tenant
    {
        Gate::forUser($admin)->authorize('initialize', Tenant::class);
        $slug = config('marketing.featured_teacher');
        $content = is_string($slug) ? config('marketing.teachers.'.$slug) : null;
        if (! is_string($slug) || ! ReservedSlugs::valid($slug) || ! is_array($content) || ! ($content['active'] ?? false)) {
            throw ValidationException::withMessages(['workspace' => 'Configure a valid active featured workspace before initialization.']);
        }
        // Validate secrets without putting a failed password in exception input or output.
        $validation = Validator::make(['password' => $password, 'name_ar' => $content['displayName']['ar'] ?? null, 'name_en' => $content['displayName']['en'] ?? null], [
            'password' => ['required', 'string', new PasswordBytes, Password::min(16)->mixedCase()->numbers()->symbols()],
            'name_ar' => ['required', 'string', 'max:255'], 'name_en' => ['required', 'string', 'max:255'],
        ]);
        if ($validation->fails()) {
            throw ValidationException::withMessages(['workspace' => 'A valid workspace name and strong independent password are required.']);
        }

        return DB::transaction(function () use ($admin, $slug, $content, $password): Tenant {
            $actor = PlatformAdmin::whereKey($admin->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('initialize', Tenant::class);
            if (Tenant::withTrashed()->where('slug', $slug)->exists() || TenantSlug::where('slug', $slug)->exists()) {
                throw ValidationException::withMessages(['workspace' => 'This workspace slug is already reserved. Existing accounts were not changed.']);
            }
            $tenant = Tenant::create(['community_enabled' => false, 'slug' => $slug, 'name_ar' => $content['displayName']['ar'],
                'name_en' => $content['displayName']['en'], 'status' => AccountStatus::Active,
                'published_at' => ($content['published'] ?? false) ? now() : null]);
            $owner = (new User)->forceFill(['tenant_id' => $tenant->id, 'name_ar' => $actor->name_ar, 'name_en' => $actor->name_en,
                'mobile' => $actor->mobile, 'password' => $password, 'role' => 'owner', 'status' => AccountStatus::Active,
                'must_change_password' => true, 'locale' => $actor->locale, 'appearance' => $actor->appearance]);
            $owner->save();
            (new ActivityLog)->forceFill(['tenant_id' => $tenant->id, 'actor_admin_id' => $actor->id,
                'action' => 'workspace.initialized', 'subject_type' => 'user', 'subject_id' => $owner->id, 'occurred_at' => now()])->save();

            return $tenant;
        });
    }
}
