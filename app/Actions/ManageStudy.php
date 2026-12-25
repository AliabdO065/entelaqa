<?php

namespace App\Actions;

use App\Models\StudentProfile;
use App\Models\StudyCard;
use App\Models\StudyGrade;
use App\Models\StudyItem;
use App\Models\StudyNote;
use App\Models\StudySession;
use App\Models\Tenant;
use App\Models\User;
use App\Support\StudyTools;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Writes to a student's own private study data, inside tenant and own-student locks. */
final class ManageStudy
{
    public const TOOL = ['item' => 'planner', 'session' => 'focus', 'card' => 'cards', 'note' => 'notes', 'grade' => 'grades'];

    private const MODEL = ['item' => StudyItem::class, 'card' => StudyCard::class, 'note' => StudyNote::class, 'grade' => StudyGrade::class];

    /** Returns the id of a saved record (used to reopen a new note). */
    public function handle(User $actor, Tenant $tenant, string $operation, array $data): ?int
    {
        [$kind, $verb] = explode('-', $operation, 2);

        return DB::transaction(function () use ($actor, $tenant, $kind, $verb, $data): ?int {
            $current = Tenant::whereKey($tenant->id)->sharedLock()->firstOrFail();
            abort_unless(in_array(self::TOOL[$kind], StudyTools::enabled($current), true), 403, __('study.disabled'));
            $student = StudentProfile::forTenant($current)->where('user_id', $actor->id)->lockForUpdate()->firstOrFail();
            if ($kind === 'session') {
                $this->logSession($current, $student, $data);

                return null;
            }
            /** @var class-string<Model> $model */
            $model = self::MODEL[$kind];
            $own = fn () => $model::forTenant($current)->where('student_profile_id', $student->id);
            $record = isset($data['id']) ? $own()->whereKey($data['id'])->firstOrFail() : null;
            match ($verb) {
                'delete' => $record->delete(),
                'toggle' => $this->toggle($current, $student, $record),
                'review' => $this->review($current, $student, $record, (bool) $data['known']),
                'save' => $record = $this->save($current, $student, $kind, $record, $data, $own),
            };

            return $verb === 'delete' ? null : $record?->getKey();
        });
    }

    private function save(Tenant $tenant, StudentProfile $student, string $kind, ?Model $record, array $data, \Closure $own): Model
    {
        if (! $record && ($limit = StudyTools::LIMITS[self::TOOL[$kind]] ?? null) && $own()->count() >= $limit) {
            throw ValidationException::withMessages([$kind === 'card' ? 'front' : 'title' => __('study.limit')]);
        }
        $fields = match ($kind) {
            'item' => ['kind' => $data['kind'], 'title' => $data['title'], 'subject' => $data['subject'] ?? null, 'due_on' => $data['due_on'] ?? null],
            'card' => ['deck' => $data['deck'], 'front' => $data['front'], 'back' => $data['back']],
            'note' => ['subject' => $data['subject'] ?? null, 'title' => $data['title'], 'body' => $data['body']],
            'grade' => ['subject' => $data['subject'], 'title' => $data['title'], 'score' => $data['score'], 'max_score' => $data['max_score'], 'taken_on' => $data['taken_on'] ?? null],
        };
        if ($kind === 'note' && $record) {
            if ((int) $data['revision'] !== $record->revision) {
                throw ValidationException::withMessages(['revision' => __('study.stale')]);
            }
            $fields['revision'] = $record->revision + 1;
        }
        if (! $record) {
            $class = self::MODEL[$kind];
            $record = new $class;
            $record->forceFill(['tenant_id' => $tenant->id, 'student_profile_id' => $student->id]);
            if ($kind === 'card') {
                $fields += ['box' => 1, 'due_on' => StudyTools::today($tenant)->toDateString()];
            }
        }
        $record->forceFill($fields)->save();

        return $record;
    }

    private function toggle(Tenant $tenant, StudentProfile $student, StudyItem $item): void
    {
        $item->forceFill(['done_at' => $item->done_at ? null : now()])->save();
        if ($item->done_at) {
            StudyTools::markDay($tenant, $student);
        }
    }

    private function review(Tenant $tenant, StudentProfile $student, StudyCard $card, bool $known): void
    {
        $box = $known ? min(5, $card->box + 1) : 1;
        $today = StudyTools::today($tenant);
        $card->forceFill(['box' => $box, 'reviews' => $card->reviews + 1, 'reviewed_at' => now(),
            'due_on' => ($known ? $today->addDays(StudyTools::INTERVALS[$box]) : $today)->toDateString()])->save();
        StudyTools::markDay($tenant, $student);
    }

    private function logSession(Tenant $tenant, StudentProfile $student, array $data): void
    {
        // The client key makes a repeated submission of the same finished session idempotent.
        $key = strtolower($data['client_key']);
        $exists = StudySession::forTenant($tenant)->where('student_profile_id', $student->id)->where('client_key', $key)->exists();
        if (! $exists) {
            (new StudySession)->forceFill(['tenant_id' => $tenant->id, 'student_profile_id' => $student->id, 'client_key' => $key,
                'subject' => $data['subject'] ?? null, 'minutes' => $data['minutes'], 'studied_on' => StudyTools::today($tenant)->toDateString()])->save();
        }
        StudyTools::markDay($tenant, $student);
    }
}
