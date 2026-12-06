<?php

namespace App\Http\Controllers;

use App\Actions\ManageAssessments;
use App\Actions\TakeAssessment;
use App\Http\Requests\AssessmentRequest;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\Group;
use App\Models\StudentProfile;
use App\Models\Tenant;
use App\Policies\AcademicPolicy;
use App\Support\DirectorySearch;
use App\Support\InstructorAccess;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class AssessmentController
{
    private function tenant(Request $r): Tenant
    {
        return $r->route('adminTenant') ?? app(TenantContext::class)->get();
    }

    private function base(Request $r): string
    {
        return $r->routeIs('admin.*') ? '/admin/tenants/'.$this->tenant($r)->id : '/'.$this->tenant($r)->slug;
    }

    private function staff(Request $r): bool
    {
        return InstructorAccess::staff($r->user());
    }

    private function chrome(Request $r): array
    {
        $t = $this->tenant($r);
        $student = ! $this->staff($r) ? StudentProfile::forTenant($t)->where('user_id', $r->user()->id)->firstOrFail() : null;

        return ['admin' => $r->routeIs('admin.*'), 'base' => $r->routeIs('admin.*') ? '/admin' : '/'.$t->slug,
            'student_base' => $student ? '/'.$t->slug.'/'.$student->slug : null, 'name' => ['ar' => $t->name_ar, 'en' => $t->name_en]];
    }

    public function index(Request $r)
    {
        $tenant = $this->tenant($r);
        $staff = $this->staff($r);
        if ($staff) {
            Gate::authorize('manage', [AcademicPolicy::class, $tenant]);
        }
        $f = $r->validate(['search' => ['nullable', 'string', 'max:100'], 'mode' => ['nullable', 'in:online,manual'], 'page' => ['nullable', 'integer', 'min:1']]);
        $q = Assessment::forTenant($tenant)->with('group')->withCount('recipients');
        if (! $staff) {
            $q->where('published_at', '<=', now())->whereNotIn('status', ['draft', 'archived'])
                ->whereHas('recipients', fn ($q) => $q->whereNull('revoked_at')->whereHas('studentProfile', fn ($s) => $s->where('user_id', $r->user()->id)));
        }
        if ($f['mode'] ?? null) {
            $q->where('mode', $f['mode']);
        }
        if ($f['search'] ?? null) {
            $like = '%'.addcslashes($f['search'], '%_\\').'%';
            $q->where(fn ($q) => $q->where('title_ar', 'like', $like)->orWhere('title_en', 'like', $like));
        }

        return Inertia::render('Assessments', ['exams' => $q->orderByDesc('id')->paginate(15)->withQueryString()->through(fn ($e) => $this->dto($e, $r)),
            'filters' => $f, 'staff' => $staff, 'base' => $this->base($r), 'management' => $this->chrome($r), 'grades' => $r->route('gradeDirectory') === true]);
    }

    public function candidates(Request $r)
    {
        Gate::authorize('manage', [AcademicPolicy::class, $this->tenant($r)]);
        $f = $r->validate(['search' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']]);

        return response()->json(['students' => StudentProfile::forTenant($this->tenant($r))->whereHas('user', fn ($q) => $q->where('status', 'active')->whereNull('deleted_at')
            ->where(fn ($q) => DirectorySearch::text($q, $f['search'] ?? '', ['name_ar', 'name_en'], ['mobile'])))
            ->with('user')->orderBy('id')->paginate(20)->withQueryString()->through(fn ($s) => ['id' => $s->id, 'name' => ['ar' => $s->user->name_ar, 'en' => $s->user->name_en]])])->header('Cache-Control', 'private, no-store');
    }

    public function editor(Request $r)
    {
        Gate::authorize('manage', [AcademicPolicy::class, $this->tenant($r)]);
        $exam = $r->route('assessment');
        if ($exam) {
            Gate::authorize('manage', $exam);
        }

        return Inertia::render('AssessmentEditor', ['exam' => $exam ? $this->dto($exam, $r) + ['questions' => $this->questions($exam, true),
            'group_ids' => $exam->assignedGroups()->pluck('group_id'), 'students' => $exam->recipients()->with('studentProfile.user')->limit(1000)->get()->map(fn ($p) => ['id' => $p->student_profile_id, 'name' => ['ar' => $p->studentProfile->user->name_ar, 'en' => $p->studentProfile->user->name_en]])] : null,
            'groups' => Group::forTenant($this->tenant($r))->where('status', 'active')->orderBy('name_en')->limit(300)->get(['id', 'name_ar', 'name_en'])->map(fn ($g) => ['id' => $g->id, 'name' => ['ar' => $g->name_ar, 'en' => $g->name_en]]),
            'base' => $this->base($r), 'management' => $this->chrome($r)]);
    }

    public function show(Request $r)
    {
        $exam = $r->route('assessment');
        Gate::authorize('view', $exam);
        $staff = $this->staff($r);
        $attempts = $exam->attempts()->forTenant($this->tenant($r))->with('studentProfile.user')->when(! $staff, fn ($q) => $q->whereHas('studentProfile', fn ($s) => $s->where('user_id', $r->user()->id)));
        $results = $exam->results()->with('studentProfile.user');
        if (! $staff) {
            $results->where('published_at', '<=', now())->whereHas('studentProfile', fn ($s) => $s->where('user_id', $r->user()->id));
        }
        $visible = $staff || $exam->results_published_at?->lte(now());

        return Inertia::render('AssessmentDetail', ['exam' => $this->dto($exam, $r), 'staff' => $staff,
            'questions' => $staff ? $this->questions($exam, true) : [], 'serverNow' => now()->toIso8601String(),
            'attempts' => $attempts->orderByDesc('id')->paginate(20, ['*'], 'attempt_page')->withQueryString()->through(fn ($a) => $this->attemptDto($a, $r)),
            'results' => $visible ? $results->orderBy('student_profile_id')->paginate(25, ['*'], 'result_page')->withQueryString()->through(fn ($v) => ['id' => $v->id, 'student_id' => $v->student_profile_id,
                'name' => ['ar' => $v->studentProfile->user->name_ar, 'en' => $v->studentProfile->user->name_en], 'mark' => $v->mark, 'feedback' => $v->feedback, 'published' => (bool) $v->published_at]) : null,
            'recipients' => $staff && $exam->mode->value === 'manual' ? $exam->recipients()->with('studentProfile.user')->orderBy('id')->paginate(25, ['*'], 'student_page')->withQueryString()->through(fn ($p) => ['id' => $p->student_profile_id, 'name' => ['ar' => $p->studentProfile->user->name_ar, 'en' => $p->studentProfile->user->name_en]]) : null,
            'base' => $this->base($r), 'management' => $this->chrome($r)]);
    }

    public function attempt(Request $r)
    {
        $exam = $r->route('assessment');
        $attempt = $r->route('examAttempt');
        Gate::authorize('attempt', [$exam, $attempt]);
        $staff = $this->staff($r);
        $visible = $staff || ($exam->results_published_at?->lte(now()) && $exam->results()->where('student_profile_id', $attempt->student_profile_id)->where('published_at', '<=', now())->exists());

        return Inertia::render('AssessmentAttempt', ['exam' => $this->dto($exam, $r), 'attempt' => $this->attemptDto($attempt, $r), 'staff' => $staff,
            // Keys/rubrics are never included in student attempt props, even after result release.
            'questions' => $this->questions($exam, $staff), 'answers' => $attempt->answers()->get()->map(fn ($a) => ['question_id' => $a->question_id, 'question_option_id' => $a->question_option_id,
                'answer_text' => $a->answer_text, 'mark' => $visible ? $a->awarded_mark : null, 'feedback' => $visible ? $a->feedback : null]),
            'serverNow' => now()->toIso8601String(), 'base' => $this->base($r), 'management' => $this->chrome($r)]);
    }

    public function mutate(AssessmentRequest $r, ManageAssessments $manage, TakeAssessment $take)
    {
        $op = $r->route('examOperation');
        $exam = $r->route('assessment');
        if (in_array($op, ['start', 'save', 'submit', 'grade'], true)) {
            $data = $take->run($r->user(), $exam, $op, $r->validated(), $r->route('examAttempt'));
            if ($op === 'start') {
                $data['url'] = $this->base($r).'/exams/'.$exam->id.'/attempts/'.$data['id'];
            }
        } else {
            $exam = $manage->run($r->user(), $this->tenant($r), $op, $r->validated(), $exam);
            $data = ['saved' => true, 'url' => $this->base($r).'/exams/'.$exam->id, 'id' => $exam->id];
        }

        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $r)
    {
        $exam = $r->route('assessment');
        Gate::authorize('manage', $exam);

        return response()->streamDownload(function () use ($exam) {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [__('assessments.csv_name'), __('assessments.csv_mark'), __('assessments.csv_maximum'), __('assessments.csv_published')], ',', '"', '');
            $exam->results()->with('studentProfile.user')->orderBy('id')->chunkById(200, function ($rows) use ($exam, $out) {
                foreach ($rows as $v) {
                    $name = app()->getLocale() === 'ar' ? $v->studentProfile->user->name_ar : $v->studentProfile->user->name_en;
                    if (preg_match('/^\s*[=+\-@]/u', $name)) {
                        $name = "'".$name;
                    }
                    fputcsv($out, [$name, $v->mark, $exam->maximum_mark, $exam->results_published_at && $v->published_at ? '1' : '0'], ',', '"', '');
                }
            });
            fclose($out);
        }, 'grades-'.$exam->id.'.csv', ['Cache-Control' => 'private, no-store', 'Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function dto(Assessment $e, Request $r): array
    {
        return ['id' => $e->id, 'title' => ['ar' => $e->title_ar, 'en' => $e->title_en], 'instructions' => ['ar' => $e->instructions_ar ?? '', 'en' => $e->instructions_en ?? ''],
            'mode' => $e->mode->value, 'status' => $e->status->value, 'maximum_mark' => $e->maximum_mark, 'duration_minutes' => $e->duration_minutes,
            'allowed_attempts' => $e->allowed_attempts, 'opens_at' => $e->opens_at?->toIso8601String(), 'closes_at' => $e->closes_at?->toIso8601String(), 'published' => (bool) $e->published_at,
            'results_published' => (bool) $e->results_published_at?->lte(now()), 'available' => app(TakeAssessment::class)->available($e), 'group_id' => $e->group_id,
            'version' => $e->version, 'edit_revision' => $e->edit_revision, 'url' => $this->base($r).'/exams/'.$e->id];
    }

    private function questions(Assessment $e, bool $keys): array
    {
        return $e->questions()->orderBy('position')->with(['options' => fn ($q) => $q->orderBy('position')])->get()->map(fn ($q) => ['id' => $q->id, 'type' => $q->type->value,
            'prompt_ar' => $q->prompt_ar, 'prompt_en' => $q->prompt_en, 'maximum_mark' => $q->maximum_mark,
            'options' => $q->options->map(fn ($o) => ['id' => $o->id, 'label_ar' => $o->label_ar, 'label_en' => $o->label_en, ...($keys ? ['is_correct' => $o->is_correct] : [])])->all()])->all();
    }

    private function attemptDto(AssessmentAttempt $a, Request $r): array
    {
        return ['id' => $a->id, 'number' => $a->attempt_number, 'status' => $a->status->value, 'revision' => $a->save_revision,
            'name' => ['ar' => $a->studentProfile->user->name_ar, 'en' => $a->studentProfile->user->name_en], 'deadline_at' => $a->deadline_at->toIso8601String(),
            'submitted_at' => $a->submitted_at?->toIso8601String(), 'graded' => (bool) $a->graded_at, 'url' => $this->base($r).'/exams/'.$a->assessment_id.'/attempts/'.$a->id];
    }
}
