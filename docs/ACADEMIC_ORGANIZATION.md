# Academic organization

Current implementation (2026-12-04): optional assistant accounts and per-teacher student/educational isolation are documented in [TEACHER_TEAM.md](TEACHER_TEAM.md). This supersedes earlier one-teacher-only/proposal wording; the single owner, separate admin guard and one-database boundaries remain.


Navigation/design update, 2026-12-03: the teacher sidebar groups all academic links under an accessible expandable Academic organization entry. Catalog/group/calendar views have responsive presentation polish without changing domain queries or permissions. See [UNIFIED_PROFILE_AND_ACADEMIC_NAV.md](UNIFIED_PROFILE_AND_ACADEMIC_NAV.md).

Teacher-scoped academic years, terms, grade levels, subjects, groups, enrollments, recurring entries and dated lessons now use real backend data. Existing demo routes remain fictional and unchanged. No calendar, recurrence, tenancy or authorization package was added.

## Identity and permissions

The current account architecture has one owner teacher per tenant. A group's assigned teacher is that tenant's owner account, with a composite tenant/ID/owner-role foreign key. There is no cross-workspace teacher assignment, automatic identity linking, extra teacher role or administrator impersonation. Teacher and administrator guards remain separate.

`AcademicPolicy` checks active accounts and trusted route tenant context. Owners manage their own workspace; active administrators inspect any explicit target tenant but can mutate only active workspaces. Students have read-only views of their current enrolled groups and their own rostered lessons. `GroupPolicy` denies access to other or archived groups with a safe 404. Definition and schedule mutations require staff authorization. All resource bindings include the target tenant, and schedule bindings include the parent group. Request `tenant_id`, roles, deletion timestamps and credential state are prohibited.

Student group details exclude the roster, candidate students, staff selectors, mobile numbers and guardian contacts. Staff receive paginated rosters and paginated candidate lookup. Student calendar aggregates use the same enrollment/roster predicates as lesson lists; counts cannot reveal other groups' lessons. Existing student-profile Schedule reads also require current enrollment and an active roster entry.

## Schema and migration

Run normal `php artisan migrate`. Never refresh an existing application database. Migration `2026_11_08_000007_add_academic_organization` preserves existing records and adds:

| Table | Columns and constraints |
| --- | --- |
| `groups` | Nullable `teacher_id`, constant `teacher_role=owner` with composite user FK; nullable unsigned-small-integer `capacity`, checked 1–1000. Null capacity means unlimited. Existing groups are backfilled from their non-deleted owner where available; nullable assignment preserves legacy ownerless data rather than inventing an account. New groups require an active assigned tenant owner. |
| `group_schedules` | Required tenant and group FKs; weekday ISO 1–7; local start/end TIME; effective start/end DATE; timezone default Africa/Cairo; optional location; Arabic/English topic; soft deletion and timestamps. Composite group FK and unique `(tenant_id,group_id,id)` support nested session references; tenant/weekday/date-window index. Checks enforce weekday bounds, ascending dates and end after start. |
| `class_sessions` | Optional schedule ID and original occurrence date; required timezone snapshot; nullable teacher ID plus owner-role composite FK. A composite `(tenant_id,group_id,group_schedule_id)` FK prevents mixing rules/groups, even within one tenant. Unique `(tenant_id,group_schedule_id,occurrence_date)` prevents duplicate recurrence instances. Both recurrence fields must be null for manual lessons or non-null for generated lessons. Tenant/teacher/start index supports conflict queries. Existing sessions keep their UTC instants and receive teacher/timezone metadata. Existing bilingual titles are the lesson topic. |
| `session_roster_entries` | Nullable `withdrawn_at`, preserving eligibility history and attendance references instead of deleting roster rows after withdrawal. |

Existing `school_years`, `terms`, `grade_levels`, `subjects` and `enrollments` tables are reused. Their tenant-leading unique constraints, composite parent FKs, dates and soft deletion remain. Group classification relationships include archived definitions for historical display. All tables named with `tenant_id` retain a non-null tenant boundary.

`academics` is newly reserved in both slug namespaces. Migration checks canonical and historical tenant/student reservations before adding a database check preventing new collisions. It refuses an already issued conflicting name instead of overwriting a workspace or student link. All existing reserved slugs remain reserved.

## Routes

Every route below exists under `/{teacherSlug}` and under the explicit administrator prefix `/admin/tenants/{adminTenant}`. Session authentication, CSRF and no-store/private response conventions remain in force.

| Suffix | Behavior |
| --- | --- |
| `GET /academics?kind=...` | Staff catalog, translated tabs, search, active/archive filter and server pagination. Kinds: school_years, terms, grade_levels, subjects. |
| `POST /academics/{definitionType}`; `PATCH /academics/{definitionType}/{id}` | Validated bilingual definition creation/editing. Terms belong to the selected year and fit its dates. Date/year changes that invalidate dependent historical groups are refused. |
| `POST /academics/{definitionType}/{id}/archive` or `/restore` | Confirmed soft archive/restore, preserving referenced records and reserved codes/dates. |
| `POST /academics/timezone` | Authorized IANA timezone configuration for new entries and lessons. Existing rules and lesson instants are not rewritten. |
| `GET, POST /groups`; `GET, PATCH /groups/{group}` | Group directory and detail, assigned subject/grade/year/optional term, owner teacher, capacity, location and bilingual description. |
| `POST /groups/{group}/archive` or `/restore` | Group archive cancels upcoming scheduled lessons without deleting accounts/history. Restore does not silently uncancel them. |
| `POST /groups/{group}/enrollments` | Enroll/remove 1–100 scoped profile IDs; duplicate enrollment is idempotent. Entire batch rolls back if any student fails capacity/ownership/conflict checks. |
| `POST /groups/{group}/schedules` | Weekly entry creation within the group's year/term dates. |
| `POST /groups/{group}/schedules/{rule}/generate` | Confirmed generation for a selected inclusive window of at most 90 days. |
| `POST /groups/{group}/schedules/{rule}/archive` | Stop future generation; already generated lessons remain explicit records and can be cancelled individually. |
| `GET /sessions?month=YYYY-MM&view=calendar\|list&day=YYYY-MM-DD` | Bilingual month calendar, optional day selection and paginated lesson list. |
| `POST /sessions`; `PATCH /sessions/{session}` | Dated lesson creation and validated topic/location/time/status editing. Statuses: scheduled, completed, cancelled; cancellation requires a reason. |

The previous administrator `/manage/groups` and `/manage/sessions` links delegate to these real views. Dashboard navigation exposes academic setup, groups and lessons. Student navigation exposes enrolled groups and the private lesson calendar; student account/profile/password flows remain intact.

## Enrollment invariants

`ManageEnrollments` is shared by academic pages, individual student edits, bulk assignment, student restore and CSV imports. Every caller already holds the tenant row lock and a transaction. This prevents bypassing capacities through a different UI and serializes competing group writes within one workspace.

One `(tenant,group,student)` row is retained permanently. Leaving sets `left_at`; rejoining clears it and preserves the first-join timestamp. Accounts, grades, attendance, task/exam recipients and old roster entries are not deleted. Capacity counts non-archived enrolled profiles, including independently suspended accounts whose seat is still reserved. Restoring a student rechecks active memberships/capacity and can fail atomically if a group has filled up.

New membership adds the student to future scheduled lesson rosters with bounded bulk upserts; an existing roster row is reactivated rather than duplicated. Withdrawal/student archive marks only future scheduled roster entries withdrawn. Past eligibility and attendance remain unchanged. Generation snapshots active enrolled student accounts. No GET request enrolls a student or records attendance.

## Scheduling, conflicts and timezones

All dated lesson instants are stored as UTC. Weekly rules store their local wall time and timezone snapshot; the tenant default is Africa/Cairo. The calendar renders instants in the workspace's current timezone with native `Intl.DateTimeFormat`, Arabic/English labels, Saturday-first weeks, month navigation and calendar/list toggles. Existing rules display their original timezone when generating or editing associated lessons.

Weekly entries are immutable recurrence definitions: stop a rule and create a replacement to change it. Generated sessions retain the original rule/date identity even if an authorized teacher reschedules a future occurrence. Re-generating a window skips every existing occurrence, including cancelled ones, and never resurrects them. Generation is atomic: any invalid DST instant or conflict rolls back every session and roster created by that request.

Conflict checks use strict interval overlap, so adjacent lessons are allowed. The application rejects overlapping recurring entries in the same timezone and actual lesson conflicts for the owner/group/classroom or students. Dated creation/generation also checks active weekly reservations before inserting an occurrence. Student group assignment checks future dated overlaps and overlapping weekly entries. The one-owner-per-tenant architecture means simultaneous lessons in different groups still conflict for the same teacher. Cross-timezone weekly reservations are resolved against UTC when creating/generating dated occurrences, preserving correct behavior across clock changes.

`LessonTime` resolves local wall times against PHP's timezone transitions and rejects both nonexistent and repeated times. It does not silently choose one side of a DST ambiguity. Recurrence is weekly and same-day at minute precision; overnight and exception-rule systems are not introduced. Generation/new lesson creation is for future lessons. Existing started sessions cannot be moved; they can be marked completed only after their end and without changing their instants. Groups with lesson/schedule/assessment history cannot silently change year/term/subject/grade/teacher assignment; use a new group for that history boundary.

## Queries, design and verification

`AcademicController` returns allowlisted DTOs with eager-loaded classification/teacher relations and indexed tenant predicates. Catalog/groups use pages of 12, lesson lists pages of 15, and roster/candidate/rule sublists have independent pagination. Calendar counts use one bounded SQL aggregate with UTC day boundaries computed by PHP, including DST; MySQL named-timezone tables are not required. Generation is synchronous and bounded to 90 days. There is no worker, cron requirement, external calendar service or new storage system.

`AcademicOrganization.vue`, `AcademicGroup.vue`, `AcademicEditor.vue`, `AcademicCalendar.vue` and `AcademicLessons.vue` reuse the approved dashboard/student layouts, PageHeader, Button, confirmation/overlay, EmptyState and ServerPagination. The new dictionary contains real Arabic/English catalog, weekday, calendar, status and form strings. Themes, direction, keyboard navigation and responsive layouts use the existing preferences and tokens.

`AcademicOrganizationTest` covers catalog validation, group assignment/archive, duplicate/capacity checks, alternate student-create bypass, multiple memberships, future rosters, weekly generation/idempotency/UTC, conflict rollback, student privacy, scoped admin/teacher access and timezone/DST behavior. The existing schema/auth/student/workspace suites remain regression coverage. Browser tests cover real setup/enrollment/generation, calendar day navigation, student read-only views, admin guard separation and mobile/desktop Arabic/English light/dark layouts. Browser fixtures are explicitly confined to an owned disposable database.

Verification, 2026-11-08:

- MySQL 8.4.13 fresh migration, complete rollback and rebuild passed with all seven migrations. The full suite passed 69 tests / 1,177 assertions after retaining the explicit workspace DTO in the new admin collection views. After the final correlated enrollment conflict queries and bulk roster upserts, all 21 academic/student tests passed / 336 assertions, including a new adversarial legacy dated/weekly collision test. These runs overlap; the academic suite now contains ten tests.
- All 17 frontend HTTP tests passed / 383 assertions. Pint, Prettier, ESLint, TypeScript and production build passed.
- Four academic browser scenarios and four existing student-management scenarios were verified. The first browser run's two expectation issues were corrected by awaiting calendar day navigation and matching the established administrator identity banner; all four academic scenarios then passed. Final mobile/desktop/language/theme and student navigation checks passed again after the visual refinements. Arabic student mobile and English staff mobile/desktop calendar screenshots were inspected.
- Normal incremental migration applied to the local application database with existing identities and credentials preserved. No fictional academic/student fixtures were seeded there. Temporary fixture credentials, servers and the owned disposable verification database are cleaned after QA; application port 8001 and MySQL port 3307 are preserved.

## Reports, own salary and meetings (2026-12-15)

See [ACADEMY_REPORTS_SALARIES_MEETINGS.md](ACADEMY_REPORTS_SALARIES_MEETINGS.md) for the additive schema, private reports/guardian boundaries, optional encrypted lesson links and owner-managed salary calculation/confirmed cash recording. An assistant can view only their own salary through the dedicated payroll path; general finance/team access remains denied. This supersedes historical exclusions only for these explicitly implemented modules.

## Permanent deletion and management-only lesson creation (2026-12-24)

Owner requests:

- Only management can add lessons: the owner, the delegate and platform admins. Instructors can no longer create recurring rules, generate occurrences or create single lessons; editing their own existing lessons is unchanged. Pages receive a `canSchedule` prop that hides the add buttons.
- Groups and lessons created by mistake can be deleted permanently (`DELETE /groups/{id}`, `DELETE /sessions/{id}`, with `confirmed`). This is management-only and runs under the same tenant lock and audit (`academic.delete`). A lesson is removed only if it has no attendance. A group is removed, together with its rules, lessons and roster entries, only if no student was ever enrolled and none of its lessons has attendance. Any restrictive foreign key, such as finance claims, salary items, assessments or tasks, also blocks deletion. A blocked delete returns `academic.delete_history` and points to archive or cancel, which remain the way to retire records that have history. Deleting a generated occurrence frees its date, so regenerating the rule can create it again.

## Dynamic academic structure and private classes (2026-12-25)

Owner request: the first client is an academy teaching Arabic to non-Arabic speakers. It has levels, not school years, terms or classroom groups, so the structure must adapt to any field.

- `tenants.academic_structure` (JSON, nullable; migration 000029) stores a preset (`school`, `levels`, `courses`, `private`) and, for every layer (`school_years`, `terms`, `grade_levels`, `subjects`, `groups`), whether it is on and its singular/plural Arabic/English names. `NULL` means the existing school behaviour. `App\Support\AcademicStructure` normalizes it; terms are forced off when years are off; groups are always on and can only be renamed.
- Owner/delegate/admin edit it from the academic settings tab (`POST /academics/structure`, `academic.structure` audit). Instructors get 403. Picking the school preset with default names stores `NULL` again.
- Groups remain the internal unit for lessons, attendance, assessments and reports, so no history schema changes. For a switched-off layer, `AcademicRequest` prohibits the field, and `ManageAcademics` fills it inside the tenant lock. A new group gets one hidden default record: year `2000-01-01..2099-12-31`, or level/subject code `_default`, which is restored if archived. An edited group keeps its existing value. Catalog tabs (`kinds`), group DTO names and the group/student forms hide switched-off layers.
- Renamed layers reach the UI through the shared `academicTerms` Inertia prop, which holds only overridden translation keys (`acLevel`, `groups`, `allGroups`, `acCreateGroup` ...) plus layer on/off flags. `usePreferences().t()` applies the overrides. Arabic names are expected with their article (المستوى) so composite phrases read naturally.
- Private one-to-one class: `POST /groups/private` with `student_profile_id`, from the student page button. It reuses the student's existing private class or creates a group with capacity 1, `private_student_profile_id`, the student's active responsible teacher (or the acting manager), hidden defaults for switched-off layers and the student's level when levels are on. It then enrolls the student through `ManageEnrollments`. Instructors can open one only for their own students (scoped lookup returns 404 otherwise). Lessons are then added by management as usual. A private class with an enrollment counts as having history: archive it rather than permanently deleting it.
