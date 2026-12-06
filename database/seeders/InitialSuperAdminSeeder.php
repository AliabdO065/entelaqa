<?php

namespace Database\Seeders;

use App\Models\PlatformActivityLog;
use App\Models\PlatformAdmin;
use App\Rules\PasswordBytes;
use App\Support\PhoneNumber;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class InitialSuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $input = config('initial-admin');
        $input['mobile'] = PhoneNumber::normalize($input['mobile'] ?? null);
        if (Validator::make($input, ['mobile' => ['required', 'string'],
            'password' => ['required', 'string', 'max:128', new PasswordBytes, Password::min(16)->mixedCase()->numbers()->symbols()],
            'name_ar' => ['required', 'string', 'max:120'], 'name_en' => ['required', 'string', 'max:120']])->fails()) {
            throw new RuntimeException('Provide valid INITIAL_ADMIN_* environment credentials; password requires 16+ characters, mixed case, a digit and a symbol.');
        }
        DB::transaction(function () use ($input): void {
            $existing = PlatformAdmin::withTrashed()->where('mobile', $input['mobile'])->first();
            if ($existing && ! $existing->trashed()) {
                return; // Never rotate credentials or reactivate an existing identity.
            }
            if (PlatformAdmin::withTrashed()->exists()) {
                throw new RuntimeException('An administrator already exists. Initial provisioning cannot add or restore accounts.');
            }
            $admin = (new PlatformAdmin)->forceFill([...$input, 'status' => 'active', 'must_change_password' => true]);
            $admin->save();
            PlatformActivityLog::create(['actor_admin_id' => $admin->id, 'action' => 'system.initial_admin_created',
                'subject_type' => 'platform_admin', 'subject_id' => $admin->id, 'occurred_at' => now()]);
        });
    }
}
