<?php

namespace App\Actions;

use App\Http\Requests\StudentRequest;
use App\Models\PlatformAdmin;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Support\AccountUsername;
use App\Support\PhoneNumber;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Synchronous, bounded import. Neither uploads, preview rows nor plaintext credentials are persisted. */
class ImportStudents
{
    public function preview(User|PlatformAdmin $actor, Tenant $tenant, UploadedFile $file): array
    {
        Gate::forUser($actor)->authorize('create', [StudentProfile::class, $tenant]);
        [$rows, $errors] = $this->parse($tenant, $file);
        $token = Crypt::encryptString(json_encode(['tenant' => $tenant->id, 'actor' => $actor::class.':'.$actor->id,
            'digest' => hash_file('sha256', $file->getRealPath()), 'expires' => now()->addMinutes(10)->timestamp, 'nonce' => bin2hex(random_bytes(16))], JSON_THROW_ON_ERROR));

        return ['rows' => $rows, 'errors' => $errors, 'valid' => $errors === [], 'preview_token' => $token];
    }

    public function confirm(User|PlatformAdmin $actor, Tenant $tenant, UploadedFile $file, string $token): array
    {
        try {
            $preview = json_decode(Crypt::decryptString($token), true, 16, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['file' => __('student.preview')]);
        }
        if (($preview['tenant'] ?? null) !== $tenant->id || ($preview['actor'] ?? '') !== $actor::class.':'.$actor->id || ($preview['expires'] ?? 0) < now()->timestamp || ! hash_equals($preview['digest'] ?? '', hash_file('sha256', $file->getRealPath()))) {
            throw ValidationException::withMessages(['file' => __('student.preview')]);
        }

        return DB::transaction(function () use ($actor, $tenant, $file): array {
            $tenant = Tenant::withTrashed()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor->fresh())->authorize('create', [StudentProfile::class, $tenant]);
            [$rows, $errors] = $this->parse($tenant, $file);
            if ($errors !== []) {
                throw ValidationException::withMessages(['file' => __('student.invalid_row')]);
            }
            $credentials = [];
            foreach ($rows as $row) {
                $credentials[] = app(ManageStudent::class)->save($actor, $tenant, $row['data'])['credentials'];
            }

            return $credentials;
        });
    }

    private function parse(Tenant $tenant, UploadedFile $file): array
    {
        $handle = fopen($file->getRealPath(), 'rb');
        try {
            $headers = fgetcsv($handle, 65536, ',', '"', '');
            if (! $headers) {
                throw ValidationException::withMessages(['file' => __('student.csv')]);
            }
            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
            $headers = array_map('trim', $headers);
            $allowed = ['name_ar', 'mobile', 'username', 'name_en', 'slug', 'status', 'grade_level_id', 'group_ids', 'guardian_name', 'guardian_mobile'];
            if (array_diff(['name_ar'], $headers) || array_diff($headers, $allowed) || count(array_unique($headers)) !== count($headers)) {
                throw ValidationException::withMessages(['file' => __('student.headers')]);
            }
            $rows = $errors = $phones = $slugs = $usernames = [];
            $line = 1;
            while (($cells = fgetcsv($handle, 65536, ',', '"', '')) !== false) {
                $line++;
                if ($cells === [null]) {
                    continue;
                }
                if (count($rows) >= 200 || count($cells) !== count($headers) || ! mb_check_encoding(implode('', $cells), 'UTF-8')) {
                    throw ValidationException::withMessages(['file' => __('student.csv')]);
                }
                $data = array_map(fn ($v) => trim($v) === '' ? null : trim($v), array_combine($headers, $cells));
                // Mobile is optional; the account still gets its generated username.
                $data['mobile'] = filled($data['mobile'] ?? null) ? (PhoneNumber::normalize($data['mobile']) ?? 'invalid') : null;
                if (! empty($data['username'])) {
                    $data['username'] = AccountUsername::normalize($data['username']);
                }
                if (! empty($data['guardian_mobile'])) {
                    $data['guardian_mobile'] = PhoneNumber::normalize($data['guardian_mobile']) ?? 'invalid';
                }
                $data['status'] = $data['status'] ?? 'active';
                $data['group_ids'] = empty($data['group_ids']) ? [] : explode('|', $data['group_ids']);
                $validator = Validator::make($data, StudentRequest::fields($tenant), (new StudentRequest)->messages());
                $rowErrors = [];
                if ($validator->fails()) {
                    foreach ($validator->errors()->messages() as $field => $messages) {
                        $rowErrors[] = $field.': '.$messages[0];
                    }
                }
                if (($data['mobile'] !== null && isset($phones[$data['mobile']])) || (! empty($data['slug']) && isset($slugs[$data['slug']])) || (! empty($data['username']) && isset($usernames[$data['username']]))) {
                    $rowErrors[] = __('student.duplicate_row');
                }
                if ($data['mobile'] !== null) {
                    $phones[$data['mobile']] = true;
                }
                if (! empty($data['username'])) {
                    $usernames[$data['username']] = true;
                }
                if (! empty($data['slug'])) {
                    $slugs[$data['slug']] = true;
                }
                $rows[] = ['line' => $line, 'data' => $data, 'errors' => $rowErrors];
                if ($rowErrors !== []) {
                    $errors[$line] = $rowErrors;
                }
            }
            if ($rows === []) {
                throw ValidationException::withMessages(['file' => __('student.csv')]);
            }

            return [$rows, $errors];
        } finally {
            fclose($handle);
        }
    }
}
