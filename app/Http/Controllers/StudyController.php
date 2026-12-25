<?php

namespace App\Http\Controllers;

use App\Actions\ManageStudy;
use App\Enums\AccountRole;
use App\Http\Requests\StudyRequest;
use App\Models\StudentProfile;
use App\Models\StudyCard;
use App\Models\StudyGrade;
use App\Models\StudyItem;
use App\Models\StudyNote;
use App\Models\StudySession;
use App\Models\User;
use App\Support\StudyTools;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A student's own private study space. Staff and platform administrators have no access to its contents. */
class StudyController
{
    private function context(Request $request): array
    {
        $tenant = app(TenantContext::class)->get();
        $user = $request->user();
        abort_unless($user instanceof User && $user->role === AccountRole::Student && $user->tenant_id === $tenant->id, 403);
        $tools = StudyTools::enabled($tenant);
        abort_if($tools === [], 403, __('study.disabled'));

        return [$tenant, StudentProfile::forTenant($tenant)->where('user_id', $user->id)->firstOrFail(), $tools];
    }

    public function index(Request $request): Response
    {
        [$tenant, $student, $tools] = $this->context($request);
        $tab = $request->route('studyTab') ?? 'today';
        abort_unless($tab === 'today' || in_array($tab, $tools, true), 404);
        $own = fn (string $model) => $model::forTenant($tenant)->where('student_profile_id', $student->id);
        $today = StudyTools::today($tenant);
        $data = ['progress' => StudyTools::progress($tenant, $student)];
        $item = fn (StudyItem $row) => ['id' => $row->id, 'kind' => $row->kind, 'title' => $row->title, 'subject' => $row->subject,
            'due_on' => $row->due_on?->toDateString(), 'done' => $row->done_at !== null];
        $week = function () use ($own, $today): array {
            $rows = $own(StudySession::class)->where('studied_on', '>=', $today->subDays(6)->toDateString())
                ->selectRaw('studied_on, SUM(minutes) AS minutes')->groupBy('studied_on')->pluck('minutes', 'studied_on')
                ->mapWithKeys(fn ($minutes, $day) => [substr((string) $day, 0, 10) => (int) $minutes]);

            return collect(range(6, 0))->map(fn ($back) => ['day' => $d = $today->subDays($back)->toDateString(), 'minutes' => $rows[$d] ?? 0])->all();
        };
        if ($tab === 'today') {
            if (in_array('planner', $tools, true)) {
                $data['agenda'] = $own(StudyItem::class)->whereNull('done_at')->where(fn ($q) => $q->whereNull('due_on')->orWhere('due_on', '<=', $today->toDateString()))
                    ->where('kind', '!=', 'exam')->orderByRaw('due_on IS NULL')->orderBy('due_on')->limit(8)->get()->map($item);
                $exam = $own(StudyItem::class)->where('kind', 'exam')->whereNull('done_at')->where('due_on', '>=', $today->toDateString())->orderBy('due_on')->first();
                $data['nextExam'] = $exam ? [...$item($exam), 'days' => (int) $today->diffInDays($exam->due_on)] : null;
            }
            if (in_array('cards', $tools, true)) {
                $data['dueCards'] = $own(StudyCard::class)->where('due_on', '<=', $today->toDateString())->count();
            }
            if (in_array('focus', $tools, true)) {
                $data['week'] = $week();
            }
        } elseif ($tab === 'planner') {
            $data['items'] = $own(StudyItem::class)->orderByRaw('done_at IS NOT NULL')->orderByRaw('due_on IS NULL')->orderBy('due_on')->orderByDesc('id')
                ->limit(StudyTools::LIMITS['planner'])->get()->map($item);
            $data['today'] = $today->toDateString();
        } elseif ($tab === 'focus') {
            $data['week'] = $week();
            $data['subjects'] = $own(StudySession::class)->where('studied_on', '>=', $today->subDays(6)->toDateString())->whereNotNull('subject')
                ->selectRaw('subject, SUM(minutes) AS minutes')->groupBy('subject')->orderByDesc('minutes')->limit(12)->get()
                ->map(fn ($row) => ['subject' => $row->subject, 'minutes' => (int) $row->minutes]);
            $data['recent'] = $own(StudySession::class)->latest('id')->limit(10)->get()
                ->map(fn ($row) => ['id' => $row->id, 'subject' => $row->subject, 'minutes' => $row->minutes, 'day' => $row->studied_on->toDateString()]);
        } elseif ($tab === 'cards') {
            $filters = $request->validate(['deck' => ['nullable', 'string', 'max:80']]);
            $data['decks'] = $own(StudyCard::class)->selectRaw('deck, COUNT(*) AS total, SUM(due_on <= ?) AS due', [$today->toDateString()])
                ->groupBy('deck')->orderBy('deck')->limit(100)->get()->map(fn ($row) => ['deck' => $row->deck, 'total' => (int) $row->total, 'due' => (int) $row->due]);
            $data['deck'] = $filters['deck'] ?? null;
            $card = fn (StudyCard $row) => ['id' => $row->id, 'deck' => $row->deck, 'front' => $row->front, 'back' => $row->back, 'box' => $row->box, 'due_on' => $row->due_on->toDateString()];
            $data['due'] = $own(StudyCard::class)->where('due_on', '<=', $today->toDateString())->when($data['deck'], fn ($q, $deck) => $q->where('deck', $deck))
                ->orderBy('due_on')->orderBy('box')->limit(50)->get()->map($card);
            $data['cards'] = $data['deck'] ? $own(StudyCard::class)->where('deck', $data['deck'])->orderBy('id')->limit(300)->get()->map($card) : [];
        } elseif ($tab === 'notes') {
            $filters = $request->validate(['note' => ['nullable', 'integer', 'min:1']]);
            $data['notes'] = $own(StudyNote::class)->latest('updated_at')->limit(StudyTools::LIMITS['notes'])->get(['id', 'subject', 'title', 'updated_at'])
                ->map(fn ($row) => ['id' => $row->id, 'subject' => $row->subject, 'title' => $row->title, 'updated_at' => $row->updated_at->toIso8601String()]);
            $note = isset($filters['note']) ? $own(StudyNote::class)->whereKey($filters['note'])->firstOrFail() : null;
            $data['note'] = $note ? $note->only(['id', 'subject', 'title', 'body', 'revision']) : null;
        } elseif ($tab === 'grades') {
            $data['grades'] = $own(StudyGrade::class)->orderBy('subject')->orderByRaw('taken_on IS NULL')->orderByDesc('taken_on')->orderByDesc('id')
                ->limit(StudyTools::LIMITS['grades'])->get()->map(fn ($row) => ['id' => $row->id, 'subject' => $row->subject, 'title' => $row->title,
                    'score' => $row->score, 'max_score' => $row->max_score, 'taken_on' => $row->taken_on?->toDateString()]);
            // Exact decimal averages from the student's own entries: total scored / total possible.
            $data['averages'] = $own(StudyGrade::class)->select('subject')->selectRaw('COUNT(*) AS entries, ROUND(SUM(score) * 100 / SUM(max_score), 1) AS percent')
                ->groupBy('subject')->orderBy('subject')->get()->map(fn ($row) => ['subject' => $row->subject, 'entries' => (int) $row->entries, 'percent' => (string) $row->percent]);
            $overall = $own(StudyGrade::class)->selectRaw('ROUND(SUM(score) * 100 / SUM(max_score), 1) AS percent')->value('percent');
            $data['overall'] = $overall === null ? null : (string) $overall;
        }

        return Inertia::render('StudySpace', [...$data, 'tab' => $tab, 'tools' => $tools, 'base' => '/'.$tenant->slug.'/study',
            'management' => ['admin' => false, 'base' => '/'.$tenant->slug, 'student_base' => '/'.$tenant->slug.'/'.$student->slug,
                'name' => ['ar' => $tenant->name_ar, 'en' => $tenant->name_en]]]);
    }

    public function mutate(StudyRequest $request, ManageStudy $action): RedirectResponse
    {
        [$tenant] = $this->context($request);
        $operation = (string) $request->route('studyOperation');
        $id = $action->handle($request->user(), $tenant, $operation, $request->validated());

        return $operation === 'note-save' && $id ? redirect('/'.$tenant->slug.'/study/notes?note='.$id, 303) : back(303);
    }
}
