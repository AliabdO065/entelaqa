# Assessments, attempts and grades

Current implementation (2026-12-04): optional assistant accounts and per-teacher student/educational isolation are documented in [TEACHER_TEAM.md](TEACHER_TEAM.md). This supersedes earlier one-teacher-only/proposal wording; the single owner, separate admin guard and one-database boundaries remain.


2026-11-17 concurrency update: student writes now use shared tenant/assessment lifecycle gates and an exclusive per-student profile lock; staff changes/expiry retain exclusive gates. This supersedes the blanket exclusive-lock wording below. Read [SCALABILITY_IMPROVEMENTS.md](SCALABILITY_IMPROVEMENTS.md) for lock order, snapshot timing, invariants and the bounded concurrency probe.

Real online exams and offline/manual grades now use the existing tenant schema and approved bilingual Vue layouts. Fictional `/demo/exams/*` and workspace previews remain separate. No package or external grading service was added.

## Publication and assignment rules

Owners manage only their workspace. Administrators use their separate guard and an explicit target tenant; students cannot perform staff actions or take another student's attempt. `AssessmentPolicy`, `AcademicPolicy`, Form Requests and nested tenant/assessment/attempt bindings enforce access. Every mutation reacquires the tenant and assessment under locks and rechecks a freshly loaded actor. Tenant IDs, roles, student identities, marks, deadlines and publication timestamps are selected server-side rather than trusted from student input.

An assessment has an optional primary classification group (optional since 2026-12-24, migration 000028; when set it must be an active group of the workspace), zero or more source groups and optional individually selected students. All references must belong to the same tenant. Publishing snapshots the union of active selected students and current active group enrollments, deduplicated into the existing `assessment_recipients` table. Maximum recipient count is 1,000; up to 20 source groups may be selected. Group membership changes do not silently rewrite an already published exam's assignment history. Account/tenant suspension still blocks student access. No grade or attempt is created for an absent/non-participating student.

Draft content can be edited and questions reordered. Draft-only question/option rows can be replaced because no attempt can reference them. Publication requires bilingual titles/instructions, valid question/option shapes, one correct option per objective question, positive points and an exact total matching the maximum. MCQ supports 2–6 options, true/false exactly two, short answers no options. Up to 100 questions are accepted. Online duration is 1–300 minutes and allowed attempts 1–10. Manual assessments have no duration or questions.

Published content, assignment snapshots, schedules, duration and attempt limits are immutable. The new-version action clones content into a separate draft linked through `supersedes_assessment_id`; it does not alter old questions, attempts or results. Lifecycle actions may close/archive an exam and independently publish/hide results. Archived assessments preserve records and disappear from student views. Grade corrections hide released reports until staff explicitly republish them.

## Attempt lifecycle and exact grading

- Starting requires a published online exam with status scheduled/open and server time in `[opens_at,closes_at)`. Its deadline is the earlier of start plus duration and exam closing time. UTC is authoritative. Browser datetime inputs explicitly convert the operator's local time to UTC; screens format times for the selected interface locale.
- Concurrent/repeated starts resume the same in-progress attempt. Only one active attempt per assessment/student is permitted by both a generated-column unique index and locked transactions. A new attempt is allowed only after the previous one is finalized and the configured limit permits it. Expired final attempts are finalized and returned rather than rolled back when a start retry cannot create another attempt.
- Student answers save through authenticated CSRF-protected POSTs with an expected attempt revision. Foreign questions/options, wrong answer shapes and stale revisions are rejected atomically. A stale tab receives HTTP 409 and must reload server-saved answers. Submitted answers cannot be changed by a late autosave.
- Explicit submission saves the current valid answer snapshot and grades within one transaction. Repeated/concurrent submission is idempotent. At or after the deadline, late payload edits are ignored and only previously saved answers are finalized. GETs never save, submit or finalize an attempt.
- MCQ/true-false award full points for the selected correct option, otherwise zero. Blank written answers receive zero; nonblank short answers remain ungraded until staff review. Review requires all short-answer scores, enforces each question maximum and uses optimistic revisions. Teacher feedback is private until release.
- Marks use DECIMAL(8,2) and integer hundredths for application arithmetic. No floating-point summation or percentage-based rounding is used. One existing `assessment_results` row is authoritative per assessment/student. The **highest fully graded attempt** wins; equal scores retain the earlier attempt number. Pending short answers never create a misleading zero final score. All attempts and answer records remain inspectable by authorized staff.
- Online results can be released after the exam closes, naturally or explicitly, and every started attempt is finalized and graded. The release action writes both assessment-level and result-level publication timestamps; hiding clears them. Students need both gates. Earlier attempts' own scores/feedback become reviewable only when a final result is published. Student pages never receive answer keys or grading notes, including after release. No key-release workflow is introduced.
- Manual/offline grades use assigned recipients only, exact bounded scores and a staff-selected confirmation action. Zero is a valid grade. Concurrent edits require the current assessment edit revision. Missing grades remain missing. Staff CSV exports include names, exact scores, maxima and publication flags, not phones, guardians, submissions or keys; formula-leading names are escaped and UTF-8/BOM supports Excel.

`ManageAssessments`, `TakeAssessment` and `Marks` hold the domain rules. Domain transitions append ID-only activity entries; system expiry uses the explicit `system.assessment.expired` action. Raw answers, keys and credentials are excluded from logs. Current V1 locks serialize workspace writes for correctness and predictable shared-hosting behavior; a future high-concurrency rollout can narrow locks after measuring contention while retaining these invariants.

## Scheduler and deployment

Run the normal incremental `php artisan migrate`; never refresh application data. Migration `000009` preserves existing assessment/attempt/result rows and defaults old assessments to one allowed attempt. The application database received this normal incremental migration after disposable verification.

Configure Laravel Scheduler every minute in production, for example a hosting cron that runs `php artisan schedule:run` from the application directory. `assessments:expire` finalizes saved answers for expired in-progress attempts in chunks under tenant/assessment locks. It is idempotent, uses no external queue and does not accept new answers. Explicit student POSTs and staff close/release also enforce expiry; the scheduler ensures abandoned browsers do not leave attempts pending indefinitely. If the scheduler is delayed, deadlines remain enforced, but passive finalization/report readiness may be delayed. Standard scheduled-command overlap protection uses the configured cache driver.

## Incremental schema

| Table | Change |
| --- | --- |
| `assessments` | Unsigned-small-integer `allowed_attempts` default 1 with CHECK 1–10; unsigned `edit_revision` default 1 for draft/manual-grade optimistic concurrency. Existing bilingual content, primary group, schedule, version link, status and release timestamps remain. |
| `assessment_attempts` | Unsigned `save_revision` default 0; generated nullable `active_student_key` equals student ID only while in progress; unique `(tenant_id,assessment_id,active_student_key)` ensures one active attempt. Existing attempt-number uniqueness remains; CHECK expands from exactly 1 to 1–10. Actual per-assessment limit is validated under lock. |
| `assessment_groups` | Required tenant, assessment and group IDs, timestamps; composite tenant-aware foreign keys with restricted deletes; unique `(tenant_id,assessment_id,group_id)` and standard `(tenant_id,id)` identity. Existing primary groups are backfilled. Model/factory and assessment relation added. |

Existing `questions`, `question_options`, `assessment_recipients`, `attempt_answers` and `assessment_results` are reused without redundant scoring tables. Their composite cross-assessment/question/option/student FKs, decimal fields and final-result uniqueness remain. Rollback refuses to narrow the attempt-number CHECK if repeated-attempt history exists; it never deletes history to make rollback possible. Initial migration/seed/rollback/rebuild was verified on the disposable MySQL database.

## Routes and UI

Staff and student exam routes are under `/{teacherSlug}`. Equivalent authorized staff routes are available under `/admin/tenants/{adminTenant}`. All routes use existing session/first-password/lifecycle middleware and private/no-store conventions. GET filters and histories use server pagination.

| Route suffix | Behavior |
| --- | --- |
| `GET /exams`, `/grades` | Assessment/grade directory with search, type filter and pagination. Student lists contain assigned published assessment metadata, including schedule/history; future content cannot be started early. |
| `GET /exams/create`, `GET /exams/{assessment}/edit` | Staff builder with bilingual content, options/keys, point values, question ordering, preview, groups and individually selected recipients. Published content displays the immutable-version notice. |
| `GET /exams/candidates` | Authorized active student search with 20-row pagination. |
| `POST /exams` | Create draft. |
| `GET /exams/{assessment}` | Staff preview/attempt/grade management or student instructions, own attempts and published results. Student metadata contains no questions before starting. |
| `POST /exams/{assessment}/{update,publish,revise,close,archive,release,hide,manual,start}` | Explicit authorized transitions; teacher actions and student start permissions are separate. |
| `GET /exams/{assessment}/attempts/{examAttempt}` | Staff review or the owning student's saved answers; no student keys or unreleased grading data. |
| `POST /exams/{assessment}/attempts/{examAttempt}/{save,submit,grade}` | Revisioned student saves/submission or staff short-answer review. |
| `GET /exams/{assessment}/export` | Staff streamed full grade CSV, chunked by 200. |

`Assessments`, `AssessmentEditor`, `AssessmentDetail` and `AssessmentAttempt` reuse existing buttons, fields, confirmation/review dialogs, pagination and dashboard/student layouts. `AssessmentShell`, `ExamQuestion`, `ExamStatus` and typed interfaces are shared. Student navigation opens the real exam list; private profile Exams/Grades rows link to authorized assessment detail. Admin tenant management links also delegate to real assessment views.

The student timer derives from server time and monotonic elapsed time, with server deadlines remaining authoritative. Autosave is debounced, revisions prevent stale writes, a visible indicator distinguishes saving/saved/unsaved, and failures preserve the current in-memory answers for retry. Before-leave prompts protect unsaved work. No answer drafts, keys or credentials are written to localStorage, persistent forms or external services. Existing encrypted Inertia history and disabled DevTools request recording remain in force. Result and question props use explicit field allowlists. Arabic/English labels, light/dark tokens and mobile wrapping follow the current design system.

## Verification

`AssessmentWorkflowTest` covers draft editing, totals, publication, immutable revision copying, assignment/attempt isolation, guest/inactive access, exact decimal scoring, duplicate submission, attempt limits/best-score selection/ties, stale-tab conflicts, foreign options, opening/closing/duration, late-payload rejection, scheduler/GET separation, short-answer review, release/hide gates, bounded manual grades and separate administrator permissions.

`scripts/verify-assessment-concurrency.php` uses a strictly guarded prefixed disposable database and independent PHP processes/MySQL connections to submit concurrent starts and submissions. It verifies one active attempt, one final exact-decimal result and no duplicate answers. It is a verification fixture, never a production provisioning command. `scripts/prepare-assessment-browser.php` inherits the existing disposable-database guard and fictional identity setup for browser checks.

Verification completed on MySQL 8.4.13: nine migrations, fictional seeding, complete rollback, rebuild and seeding passed; the final full MySQL suite passed **95 tests / 1,568 assertions**. The existing HTTP frontend suite passed **17 tests / 383 assertions**. A focused rerun of the 13 assessment cases plus the concrete-model factory inventory passed **14 tests / 243 assertions**, including the new assignment model/factory. The standalone independent-connection concurrency check passed for both start and submission.

All **five assessment browser scenarios passed**: staff-created offline grades and release, student autosave/submission, written review/close/release, locale/theme/responsive/keyboard checks and own-student published results/export denial. Arabic and English desktop/mobile screenshots were inspected at 360 and 1440 pixels in light/dark. Browser verification caught and fixed reactive-proxy cloning when opening the editor; offline creation and online attempt/review use actual guarded disposable MySQL data. Pint, Prettier, ESLint, Vue TypeScript and the production Vite build passed. No dependency was installed. The initial concurrency/HTTP fixtures and private credentials are restricted to the disposable test database; they are not production credentials or public signup flows.

Operational requirement: configure the hosting scheduler as described above. Deadlines are enforced on every student write even if a scheduler run is delayed; unattended attempt finalization requires scheduler execution. No claim of deployment cron configuration is made by the application tests.
