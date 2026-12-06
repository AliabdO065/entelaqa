# Connected student portal and individual tasks

Current implementation (2026-12-04): optional assistant accounts and per-teacher student/educational isolation are documented in [TEACHER_TEAM.md](TEACHER_TEAM.md). This supersedes earlier one-teacher-only/proposal wording; the single owner, separate admin guard and one-database boundaries remain.


The student profile root and `/overview` now show a real learning dashboard. Staff profiles keep their existing management overview. Tasks now support teacher creation, assignment snapshots, self-reported student progress and staff completion/history views. Existing `/demo/*` pages remain fictional; no package or chart library was added.

## Student dashboard and privacy

`StudentManagementController::show` authorizes the bound profile before building any props. `StudentDashboardData` receives only that authorized student and trusted tenant URLs. The dashboard includes personal identity/private photo, recent published grades, a valid weighted average, currently open assigned exam links, own attempt history, upcoming rostered lessons, attendance counts, task progress/current tasks, an actual private QR card, account settings and the existing password-change route. Locale/theme controls remain shared. There is no student role/mobile editing endpoint or new credential flow.

Every result list requires both the result and assessment publication timestamps and excludes archived assessments. The average is **100 × sum of valid published marks / sum of their maxima**, rounded to two decimal places using integer hundredths. Scores outside zero–maximum, zero maxima, pending short answers, missing grades and hidden results do not enter this statistic. No grades produces null/“no published grades”, rather than a fabricated zero. Grade bars normalize each displayed result by its own maximum; the overall average is weighted, not an unlabelled average of unequal raw marks.

Available exams require the student's non-revoked recipient row, publication, permitted status and the server opening/closing window. Own attempt history contains status and links, without answer keys, scores or unreleased feedback. Exam start, attempt-count and result gates remain authoritative in the assessment module. Upcoming lessons require the student's non-withdrawn roster entry, a currently enrolled active group and a future scheduled session; they are ordered by actual start time. Attendance rate uses present plus late divided by present plus late plus absent; excused/unmarked lessons are excluded and this is explained on screen.

Tasks and progress aggregates include only the student's non-revoked assignments to published, visible tasks. Student task props never contain peer assignments, completion totals, names, phones, submissions or guardian/staff fields. Staff completion aggregates are computed only for staff. Queries never serialize Eloquent models indiscriminately. The dashboard's QR URL is generated from canonical `APP_URL`, matching the existing card module; QR possession is still identification, not authentication.

Dashboard lists are bounded to six grades, five open exam previews, five own attempt previews, four upcoming lessons and five current unfinished tasks. Available-exam totals and task/attendance aggregates cover the full eligible set. Relationships are eager loaded, aggregate queries run in SQL and joins include both tenant and parent IDs. Data is never loaded per displayed row. Lists link to existing paginated detail pages. A reload button displays a genuine loading skeleton while refreshing dashboard props; empty sections and absent statistics are explicitly labelled. Lightweight progress bars expose accessible numeric values and text labels, without external charting or analytics.

## Task creation and assignment

Staff create bilingual titles/descriptions, optional instructions, priority (low/normal/high), an optional UTC due date, source groups and/or individually selected students. The existing staff candidate search is reused with 20-row pagination. Up to 20 groups and 1,000 individual candidates are accepted; publishing caps the deduplicated union at 1,000 recipients. Groups and accounts must be active and in the trusted tenant. A student may receive a task without group membership, supporting additional individual work.

Drafts can be edited with an expected edit revision. Draft-only target replacement cannot remove legacy submission history. Publishing captures the union of selected students and current group members into `task_assignments`. Published content and recipients stay fixed; use another task for additional work. Archiving hides the task from students while preserving assignments, completion history and legacy submissions. There is no destructive delete endpoint.

Enrollment changes never revoke, delete or recreate published task assignments. The original `assigned_at`, progress, completion timestamp and audit history survive group withdrawal/re-enrollment and student account archiving. Restoring an account restores access to still-visible assignments. Revoked assignments or archived tasks cannot be updated by students. Existing `task_submissions` retain their separate legacy/future written-submission semantics; their statuses are not reinterpreted as student progress, and migration does not invent prior completion.

## Progress and permissions

Students may explicitly select To Do, In Progress or Done for their own assignment. Progress can be reopened; marking Done sets server `completed_at`, reopening clears the current timestamp while retaining all historical transitions. Due dates are planning deadlines, not exam cutoffs: overdue work can still be updated. Teacher/admin screens inspect progress and history; they cannot mark a student's work as completed through this endpoint.

`TaskPolicy`, `AcademicPolicy`, the profile Policy, `TaskRequest` and explicit tenant/task/assignment bindings enforce every private action. Staff mutation transactions lock the trusted tenant then task; progress additionally locks the assignment and rechecks a fresh actor. An expected progress revision rejects stale changes with 409. An identical retried status succeeds without creating a duplicate transition. Each actual change increments the revision and appends old/new status, actor and timestamp to `task_assignment_changes`. General activity logs contain entity IDs and action names, not descriptions, private submissions or credentials.

All writes are authenticated POSTs with CSRF and throttles. GET pages/history do not change progress. Submitted tenant/role/identity/publication/completion fields cannot override server authority. Same-tenant peer assignment access and cross-tenant manipulated URLs fail with safe 403/404 responses. Admins retain a separate guard and explicit tenant context, without impersonation. Existing private/no-store headers, encrypted Inertia history and disabled DevTools prop recording remain in place. No private task/dashboard data is put into persistent forms, localStorage or external services.

## Schema and upgrade

Apply normal `php artisan migrate`, never refresh application data. Migration `2026_11_09_000010_add_student_task_progress` preserves all existing records:

| Table | Change / boundary |
| --- | --- |
| `tasks` | Nullable bilingual description TEXT columns; priority VARCHAR(16) default normal, CHECK low/normal/high; unsigned edit revision default 1. Existing required instruction fields store empty strings when optional instructions are omitted. Legacy task instructions remain unchanged. |
| `task_assignments` | Progress VARCHAR(16) default todo with CHECK; unsigned progress revision default 1; nullable completion/change timestamps; CHECK ties completion timestamp to Done status; tenant/student/progress index. Existing unique `(tenant_id,task_id,student_profile_id)` and composite foreign keys remain. |
| `task_assignment_changes` | Required tenant, composite assignment FK, revision, old/new checked progress values, composite tenant/user actor FK, occurred-at and standard timestamps. Unique `(tenant_id,task_assignment_id,revision)` prevents duplicate audit versions; standard tenant/id identity supports tenant boundaries. Model, relationships and factory are provided. |

Existing tasks, group targets, individual assignments and submissions are reused. Bulk assignment inserts are chunked at 200 and pre-deduplicated under the tenant lock. Migration rollback refuses to discard existing task progress history. MySQL fresh migration/seeding, full rollback and rebuilding are verified in the owned disposable database.

## Routes and components

Task suffixes exist under `/{teacherSlug}` and `/admin/tenants/{adminTenant}`. Student overview remains at the protected canonical profile URL; aliases still authorize before redirecting.

| Suffix | Contract |
| --- | --- |
| `GET /tasks` | Staff tenant task directory or student's own published assignments; search/status filter and server pagination of 15. |
| `GET /tasks/create`, `/tasks/{managedTask}/edit` | Staff creation/draft editing. |
| `POST /tasks` | Create draft; 30/minute throttle. |
| `GET /tasks/{managedTask}` | Task details; staff completion counts and paginated roster of 25, or the student's sole own assignment. |
| `POST /tasks/{managedTask}/{update,publish,archive}` | Validated staff operations; 60/minute throttle. |
| `POST /tasks/{managedTask}/assignments/{taskAssignment}/progress` | Own-student revisioned progress update; 60/minute throttle. |
| `GET /tasks/{managedTask}/assignments/{taskAssignment}/history` | Authorized status/time history, 20/page. |
| `GET /{studentSlug}/tasks` | Existing student URL delegates to the real own-task list after profile authorization; staff profile tabs retain their individual timeline. |

`StudentDashboard`, `Tasks`, `TaskEditor` and `TaskDetail` use the approved layouts and shared form/dialog/confirmation/pagination components. New reusable components include `TaskShell`, `TaskBadge`, `TaskProgressControl`, `StudentTargetPicker`, `LearningSection` and accessible `ProgressBar`. Existing student account/password/card screens and teacher design tokens are preserved. Dictionaries include actual Arabic and English strings, logical direction, visible focus and translated status labels. Student navigation opens real tasks; administrator tenant management links delegate to the real staff directory.

## Verification

`StudentPortalTaskTest` covers assignment snapshots/deduplication, private drafts, peer/tenant tampering, teacher/admin mutation denial, idempotent progress, stale revisions, reopening and history, withdrawal preservation, additional individual work, archive/revocation, guest access, dashboard private fields, weighted grade release gates, chronological enrolled lessons and query/payload bounds. Increasing the student's tasks by 20 must keep query count constant (at most one additional query), at most 42 dashboard request queries and under 100KB HTML in the fixture; only five current tasks are returned. Factories include the new history model.

`prepare-student-portal-browser.php` inherits the strict disposable testing/database guard before preparing fictional credentials, a private task and a future lesson. Browser tests cover real student progress/history and account links, teacher task creation/inspection, private dashboards, empty filters, keyboard use and Arabic/English × light/dark × mobile/desktop. No production identities or credentials are used.

The full MySQL suite passed **105 tests / 1,722 assertions**, and the existing HTTP frontend suite passed **17 tests / 383 assertions**. All ten migrations, fictional seeding, complete rollback and rebuilding passed. The normal incremental migration was applied to application data without refreshing it. The four new browser scenarios passed; mobile/desktop Arabic and English screenshots were inspected and mobile summary cards were subsequently compacted to two columns. `verify-task-concurrency.php` additionally tested independent PHP/MySQL connections: identical parallel retries produced one transition, while competing changes yielded one success and one 409 with complete revision history. No production data was used in these tests.

The responsive browser case passed again after compacting the cards, and its final screenshots were inspected. Final Pint, Prettier, ESLint, Vue TypeScript and production Vite build checks passed. Temporary browser servers, fictional browser credential files and the owned verification database were removed; the application server, persistent MySQL service and application records were retained.

## Student section navigation, 2026-12-03

StudentLayout now uses Inertia Link for section visits, preserving native URLs, modified clicks, browser history and server authorization without full-document reloads. The compact active-section buttons use a responsive wrapping grid rather than horizontal scrolling; desktop columns adapt to the available section count. Mobile/tablet use multiple rows without hiding account or card links. These are route navigation links with aria-current, not simulated ARIA tabs or a persistent private data cache. No backend or permission changes. Prettier, ESLint, TypeScript and production build passed. A focused browser test passed across 360/768/1440px, Arabic/English and light/dark, checking link bounds and that profile/overview visits issue no document navigation. The final grid was rechecked directly in Chrome and mobile/desktop screenshots inspected. Windows Playwright teardown required stopping only the temporary QA PHP listeners on 8052/8053 after workers finished; the application server was preserved.
