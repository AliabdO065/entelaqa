<?php

namespace App\Actions;

use App\Enums\AccountRole;
use App\Enums\AccountStatus;
use App\Http\Requests\StudentRequest;
use App\Models\ActivityLog;
use App\Models\PlatformAdmin;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Support\AccountPasswords;
use App\Support\AccountUsername;
use App\Support\InstructorAccess;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ManageStudent
{
    public function save(User|PlatformAdmin $actor, Tenant $tenant, array $data, ?StudentProfile $student = null, ?UploadedFile $photo = null): array
    {
        $newFile = null;
        $oldFile = null;
        try {
            $result = DB::transaction(function () use ($actor, $tenant, $data, $student, $photo, &$newFile, &$oldFile): array {
                $tenant = $this->lock($actor, $tenant);
                InstructorAccess::targets(InstructorAccess::refreshActor($actor), $tenant, $data);
                if (is_string($data['username'] ?? null)) {
                    $data['username'] = AccountUsername::normalize($data['username']);
                }
                $target = $student ? StudentProfile::forTenant($tenant)->whereKey($student->id)->lockForUpdate()->firstOrFail() : new StudentProfile;
                if ($student) {
                    Gate::forUser(InstructorAccess::refreshActor($actor))->authorize('update', $target);
                }
                Validator::make($data, StudentRequest::fields($tenant, $student), (new StudentRequest)->messages())->validate();
                $secret = $student ? null : $this->secret();
                $account = $student ? $target->user()->lockForUpdate()->firstOrFail() : (new User)->forceFill(['tenant_id' => $tenant->id, 'role' => 'student', 'password' => $secret, 'must_change_password' => true]);
                $username = filled($data['username'] ?? null) ? $data['username'] : $account->username;
                $revoke = $student && ($account->mobile !== ($data['mobile'] ?? null) || $account->status->value !== ($data['status'] ?? 'active') || $username !== $account->username);
                $account->forceFill(['username' => $username]);
                $account->forceFill(['name_ar' => $data['name_ar'], 'name_en' => $data['name_en'] ?? $data['name_ar'], 'mobile' => $data['mobile'] ?? null, 'status' => $data['status'] ?? 'active']);
                if ($revoke) {
                    $account->auth_version++;
                    $account->remember_token = null;
                }
                $account->save();
                $slug = $data['slug'] ?? ($student?->slug ?? 's-'.bin2hex(random_bytes(8)));
                if ($student && $slug !== $target->slug) {
                    $target->slugs()->create(['tenant_id' => $tenant->id, 'slug' => $slug]);
                }
                $target->forceFill(['tenant_id' => $tenant->id, 'user_id' => $account->id, 'slug' => $slug]);
                if (! $student && $actor instanceof User) {
                    $target->forceFill(['assigned_teacher_user_id' => $actor->id, 'assigned_teacher_user_role' => $actor->role->value]);
                }
                $target->fill(Arr::only($data, ['grade_level_id', 'guardian_name', 'guardian_mobile', 'teacher_notes', 'biography']));
                $oldFile = $target->photo_path;
                $target->save();
                if ($account->status !== AccountStatus::Active) {
                    app(AccrueStudentFees::class)->stop($tenant, $target->id);
                }
                if ($photo) {
                    $newFile = $photo->store('student-photos/'.$tenant->id.'/'.$target->id, 'local');
                    if (! $newFile) {
                        throw new \RuntimeException('Private photo storage failed.');
                    }
                    $target->photo_path = $newFile;
                } elseif ($data['remove_photo'] ?? false) {
                    $target->photo_path = null;
                }
                $target->save();
                if (array_key_exists('group_ids', $data)) {
                    $this->groups($target, $data['group_ids']);
                }
                $this->audit($actor, $target, $student ? 'student.updated' : 'student.created');

                return ['student' => $target, 'credentials' => $secret ? $this->credentials($account, $tenant, $secret) : null];
            });
        } catch (\Throwable $e) {
            if ($newFile) {
                Storage::disk('local')->delete($newFile);
            }
            if ($e instanceof QueryException && ($e->errorInfo[1] ?? null) === 1062) {
                if (str_contains($e->errorInfo[2] ?? '', 'users_tenant_id_username_unique')) {
                    throw ValidationException::withMessages(['username' => __('identity.username_taken')]);
                }
                throw ValidationException::withMessages([str_contains($e->getMessage(), 'mobile') ? 'mobile' : 'slug' => __('student.duplicate')]);
            }
            throw $e;
        }
        if ($oldFile && $result['student']->photo_path !== $oldFile) {
            Storage::disk('local')->delete($oldFile);
        }

        return $result;
    }

    public function operate(User|PlatformAdmin $actor, Tenant $tenant, array $ids, array $data): array
    {
        return DB::transaction(function () use ($actor, $tenant, $ids, $data): array {
            $tenant = $this->lock($actor, $tenant);
            $actor = InstructorAccess::refreshActor($actor);
            InstructorAccess::targets($actor, $tenant, $data);
            if ($data['action'] === 'reset' && ! Hash::check($data['current_password'] ?? '', $actor->getAuthPassword())) {
                throw ValidationException::withMessages(['current_password' => __('identity.current_password')]);
            }
            // Permanent deletion is management-only: owner, delegate or platform administrator.
            abort_if($data['action'] === 'delete' && $actor instanceof User && $actor->role === AccountRole::Instructor, 403);
            $students = StudentProfile::withTrashed()->forTenant($tenant)->whereNull('purged_at')->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            abort_unless($students->count() === count($ids), 404);
            $credentials = [];
            foreach ($students as $student) {
                Gate::forUser($actor)->authorize('update', $student);
                $account = $student->user()->withTrashed()->lockForUpdate()->firstOrFail();
                if ($data['action'] === 'delete') {
                    $files = app(PurgeStudent::class)->run($tenant, $student, $account);
                    DB::afterCommit(fn () => Storage::disk('local')->delete($files));
                    $this->audit($actor, $student, 'student.delete');

                    continue;
                }
                if ($data['action'] === 'restore') {
                    if (! $student->trashed()) {
                        throw ValidationException::withMessages(['action' => __('student.invalid_state')]);
                    }
                    $student->restore();
                    $account->restore();
                    $account->status = AccountStatus::Active;
                } else {
                    if ($student->trashed()) {
                        throw ValidationException::withMessages(['action' => __('student.invalid_state')]);
                    }
                    if ($data['action'] === 'archive') {
                        app(AccrueStudentFees::class)->stop($tenant, $student->id);
                        $student->delete();
                        $account->status = AccountStatus::Archived;
                        $account->delete();
                    } elseif ($data['action'] === 'groups') {
                        Validator::make($data, ['group_ids' => StudentRequest::fields($tenant)['group_ids'], 'group_ids.*' => StudentRequest::fields($tenant)['group_ids.*']])->validate();
                        $this->groups($student, $data['group_ids']);
                    } elseif ($data['action'] === 'reset') {
                        $secret = $this->secret();
                        $account->forceFill(['password' => $secret, 'must_change_password' => true, 'password_changed_at' => now()]);
                        $credentials[] = $this->credentials($account, $tenant, $secret);
                    }
                }
                if ($data['action'] !== 'groups') {
                    $account->auth_version++;
                    $account->remember_token = null;
                }
                $account->save();
                if ($data['action'] === 'restore') {
                    $ids = $student->groups()->wherePivotNull('left_at')->where('groups.status', 'active')->pluck('groups.id')->all();
                    app(ManageEnrollments::class)->replace($student, $ids);
                } elseif ($data['action'] === 'archive') {
                    app(ManageEnrollments::class)->withdraw($student);
                }
                $this->audit($actor, $student, 'student.'.$data['action']);
            }

            return $credentials;
        });
    }

    private function lock(User|PlatformAdmin $actor, Tenant $tenant): Tenant
    {
        $locked = Tenant::withTrashed()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
        Gate::forUser(InstructorAccess::refreshActor($actor))->authorize('create', [StudentProfile::class, $locked]);

        return $locked;
    }

    private function groups(StudentProfile $student, array $ids): void
    {
        app(ManageEnrollments::class)->replace($student, $ids);
    }

    private function secret(): string
    {
        return AccountPasswords::generate();
    }

    private function credentials(User $account, Tenant $tenant, string $secret): array
    {
        return ['name' => $account->name_ar, 'mobile' => $account->mobile, 'username' => $account->username, 'password' => $secret, 'login_url' => '/'.$tenant->slug.'/login'];
    }

    private function audit(User|PlatformAdmin $actor, StudentProfile $student, string $action): void
    {
        (new ActivityLog)->forceFill(['tenant_id' => $student->tenant_id, $actor instanceof PlatformAdmin ? 'actor_admin_id' : 'actor_user_id' => $actor->id,
            'action' => $action, 'subject_type' => 'student_profile', 'subject_id' => $student->id, 'occurred_at' => now()])->save();
    }
}
