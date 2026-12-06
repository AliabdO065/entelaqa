# Implemented MySQL schema

Migration 000019 adds the private file library described in [LEARNING_RESOURCES.md](LEARNING_RESOURCES.md): one tenant-owned table, composite uploader/account constraint, bounded size and archive history. The separate teacher-team document is a proposal only; it does not change current user roles or ownership.

Migration 000018 adds the five financial tables documented in [FINANCE.md](FINANCE.md), with DECIMAL amounts, composite tenant/student/type relationships, current-plan/source/request uniqueness, encrypted notes, restrictive history and financial factories. The occupied application upgrade adds only new tables and the migration record; rollback refuses populated financial history. The owned schema verifier now includes this migration in its guarded username rollback/rebuild sequence.

Migration 000017 adds `portfolios` and `portfolio_handles`, reserving independent global public handles while preserving tenant-owned identities and composite FKs. See [PERSONAL_PORTFOLIOS.md](PERSONAL_PORTFOLIOS.md).

Migration 000016 adds `community_posts.closes_at`, parent-kind uniqueness/CHECKs and three tenant-owned tables: `community_poll_options`, `community_poll_votes`, `community_challenge_submissions`. Exact fields, indexes and tenant/type boundaries are in [POLLS_AND_WEEKLY_CHALLENGES.md](POLLS_AND_WEEKLY_CHALLENGES.md). Existing records and account credentials remain unchanged.

Migration 000015 adds only the two tenant-owned community tables detailed in [COMMUNITY.md](COMMUNITY.md). Existing account/educational tables and credentials are unchanged; no activity is seeded into the application automatically.

Migration 000014 adds global identifier-first non-unique indexes on tenant `users` mobile/username and `student_profiles` slug. Existing tenant-first uniqueness, FKs and columns are unchanged. See [SCALABILITY_IMPROVEMENTS.md](SCALABILITY_IMPROVEMENTS.md).

Migration 000014 adds `users_mobile_directory_ix (mobile, tenant_id)`, `users_username_directory_ix (username, tenant_id)` and `student_slug_directory_ix (slug, tenant_id)`. These are non-unique platform-lookup indexes, not replacement tenant boundaries. No tables or columns change. [SCALABILITY_IMPROVEMENTS.md](SCALABILITY_IMPROVEMENTS.md) records search and concurrency verification.

Migration 000013 adds tenant usernames and a preserving backfill, without new tables or credential changes. See [PHONE_AND_USERNAME_LOGIN.md](PHONE_AND_USERNAME_LOGIN.md) for the non-null ASCII column, per-tenant unique index, format CHECK, update authorization and tested upgrade behavior.

Final audit update (2026-11-09): [STAGE_COMPLETION_MATRIX.md](STAGE_COMPLETION_MATRIX.md) and [FINAL_ARCHITECTURE_SUMMARY.md](FINAL_ARCHITECTURE_SUMMARY.md) are the current implementation inventory. Older milestone/future-tense statements below are historical and do not override the delivered domain contracts. Deployment and remaining environment gates are in [DEPLOYMENT.md](DEPLOYMENT.md) and [OUTSTANDING_ISSUES.md](OUTSTANDING_ISSUES.md).

Public marketing and contact are now connected to the database. [PUBLIC_CONTACT_AND_SETTINGS.md](PUBLIC_CONTACT_AND_SETTINGS.md) is the current contract for public submissions, anti-spam, separate platform/tenant inboxes, encrypted staff notes, editable bilingual site/teacher branding, controlled photos and SEO. It supersedes historical mock-contact/config-only content notes below. Public signup remains disabled.

Migration `000010` implements task progress without replacing legacy submissions. [STUDENT_PORTAL_AND_TASKS.md](STUDENT_PORTAL_AND_TASKS.md) documents task descriptions/priority, assignment progress/revisions, checked completion timestamps, composite audit references and the history-preserving rollback guard. The connected student dashboard reuses existing grades/exams/rosters/attendance/cards; it adds no dashboard tables.

Migration `000009` extends existing assessments/attempts and adds `assessment_groups` for real assessment workflows. See [ASSESSMENTS.md](ASSESSMENTS.md) for exact columns, constraints and relationships. One-attempt-only checks now permit 1–10, with per-assessment limits and one-active-attempt uniqueness; final-result uniqueness remains unchanged.

Migration `000008` adds private QR card identifiers, attendance-window metadata, record revisions and correction history. [QR_ATTENDANCE.md](QR_ATTENDANCE.md) documents all changed tables, relationships, indexes and the corresponding implemented workflows. The original schema-stage absence of attendance endpoints below is historical.

Migration `000007` adds the academic organization schema described in [ACADEMIC_ORGANIZATION.md](ACADEMIC_ORGANIZATION.md): group owner/capacity, weekly `group_schedules`, session occurrence/teacher/timezone metadata, composite group/rule constraints and roster withdrawal markers. Existing academic definition and enrollment tables are reused.

Migration `000006` adds student-management profile fields, encrypted guardian contacts, a composite grade-level FK and permanent tenant-specific `student_slugs`. See [STUDENT_MANAGEMENT.md](STUDENT_MANAGEMENT.md) for the exact incremental schema and relationships. Bounded CSV imports now use a stateless preview/confirm transaction without import tables.

Subsequent milestone: [AUTHENTICATION.md](AUTHENTICATION.md) adds real session authentication, Policies and scoped read-only private responses using this schema, without changing tables. The paragraph below records the original schema-stage scope. Default `DatabaseSeeder` now provisions the initial admin from environment credentials; invoke `SampleDataSeeder` explicitly for fictional local/testing data.

Schema milestone, 2026-11-07. Four dependency-ordered Laravel migrations create **28 domain tables** in one MySQL database. Eloquent models, relationships, seven backed enums, factories and a guarded fictional seeder accompany them. No application records are connected to Vue, and no provisioning, login, attendance, submission, grading or publishing endpoint is added.

## Decisions and changes from the proposal

- Tenant accounts use the requested `users` name. `platform_admins` remains a separate table/model/session provider, preserving the established independent-admin identity contract. `users.tenant_id` is required; an admin who teaches also needs an independent owner user. A tenant's globally unique `slug` is the public teacher/workspace slug.
- **Every `tenant_id` column is non-null.** Academic definitions are local to each tenant. Platform contact leads and activity logs use separate global tables with no tenant column. There are no mixed null-tenant inbox/log rows, nullable educational records, automatic account linking or per-teacher databases.
- `student_profiles` replaces `students`, `enrollments` replaces group memberships and `class_sessions` replaces classroom sessions. A profile belongs to one student user and can have many enrollments in that same tenant.
- `assessments` unifies manual grade items and online papers. One concrete assessment row represents one version/snapshot; `supersedes_assessment_id` links a replacement and `version` identifies its revision. A future publishing action must freeze published content and produce a new assessment row for edits. Separate version/container/assignment systems are not added speculatively.
- `assessment_results` is the only final aggregate mark authority, unique per assessment/student. Attempts contain timing/status, not another authoritative aggregate score. Per-answer awarded marks support objective and manual marking. Online results identify an attempt belonging to the same assessment/student; manual results have no attempt and require a grader.
- The new request expands question types to `mcq`, `true_false` and `short_answer`. Short answers store text and nullable awarded marks until a teacher grades them. No grading engine is implemented.
- Dated sessions, explicit session rosters, assessment recipients and task recipients preserve historical eligibility. Weekly recurrence generation, imports, payment/chat/video, public signup, attachments, platform CMS and database-backed framework infrastructure tables remain deferred. Current session/cache/queue drivers do not require those infrastructure tables.

## Conventions and integrity

All tables have unsigned BIGINT `id`, UTC `created_at`/`updated_at`. Tenant-owned tables additionally have required `tenant_id → tenants.id`, `UNIQUE(tenant_id,id)` and a tenant-leading index. Every reference to another tenant-owned record includes `tenant_id` in its FK; independent tenant and parent keys are not substituted for a composite FK. The few additional context/type/actor discriminator columns make mismatched links rejectable by the database; they are constrained copies, not separate business authorities.

Names and instructional content use separate `_ar`/`_en` columns. Phones use canonical international syntax, ASCII binary comparison and length 16. Slugs use ASCII binary comparison, length 3–64, canonical lowercase syntax and the central reserved-slug registry. Additional whitespace/newline characters are rejected. Identifier uniqueness includes archived/soft-deleted rows, so deleting an identity does not release its slug or phone.

Marks are `DECIMAL(8,2)` with nonnegative/positive checks as appropriate and Eloquent `decimal:2` casts returning strings. Do not calculate authoritative marks with JavaScript/PHP floating point. Status/type/role values are bounded strings with case-sensitive CHECK validation; shared domain states have backed PHP enums. Appearance supports light/dark, default light, following the latest approved UI contract.

The MySQL connection uses InnoDB, `utf8mb4`, strict mode and UTC. Migrations reject non-MySQL engines/MariaDB and require MySQL 8.0.16+ for enforced checks; 8.4 is the target and the tested runtime is **MySQL 8.4.13**. This is not a SQLite compatibility test.

All FKs restrict physical parent deletion. No tenant/account/group deletion cascades through educational history. Domain lifecycle uses status and soft deletion where listed. Pure pivot cleanup, draft question deletion and eventual retention purges must be explicit authorized operations; schema rollback is a development operation, not a lifecycle API.

`?` below means nullable. Common columns/tenant keys above are not repeated. Detailed constraint names are in the migrations.

## Identity and academic tables

| Table / model | Columns beyond common conventions | Relationships, indexes and boundaries |
| --- | --- | --- |
| `tenants` / Tenant | `slug`, `name_ar/en`, `bio_ar/en?`, `public_contact_phone?`, `timezone` default Africa/Cairo, `default_locale` default ar, `status`, `published_at?`, `deleted_at?` | Global workspace registry; no tenant_id. Permanent UQ slug; IX(status,published_at). Has users, profiles, academic definitions, groups, sessions, assessments, tasks and tenant leads/logs. Public phone is an explicit publication field, never inferred from login mobile. |
| `platform_admins` / PlatformAdmin | `name_ar/en`, `mobile`, `password`, `status`, `locale`, `appearance`, `must_change_password` default true, `auth_version` default 1, `password_changed_at?`, `last_login_at?`, `remember_token?`, `deleted_at?` | Global, permanent UQ mobile. Separate Authenticatable model and `admin` guard/provider; no tenant_id or tenant role inheritance. Has tenant/platform activity logs. |
| `users` / User | Same account columns, plus `role` owner/student and generated `owner_tenant_key?` | UQ(tenant,mobile), UQ(tenant,id,role), IX(tenant,role,status). Generated key is tenant_id for an undeleted owner, otherwise NULL; its UQ permits at most one undeleted owner per workspace. Exact-one-owner provisioning remains transactional domain work. Belongs to tenant; has one student profile when student. |
| `student_profiles` / StudentProfile | `user_id`, constant `user_role=student`, `slug`, `reference?`, `teacher_notes?`, `deleted_at?` | UQ(tenant,user), UQ(tenant,slug), UQ(tenant,reference). Composite role FK requires a student user of the same tenant. Identity/contact/password are not copied here. Has enrollments, roster entries, attendance, assessment recipients/attempts/results and task assignments. |
| `school_years` / SchoolYear | `name_ar/en`, `starts_on`, `ends_on`, `deleted_at?` | Tenant-local. UQ(tenant,starts_on); CHECK end >= start. Has terms and groups. |
| `terms` / Term | `school_year_id`, `name_ar/en`, `starts_on`, `ends_on`, `deleted_at?` | Tenant/year composite FK; UQ(tenant,year,id), UQ(tenant,year,starts_on). CHECK end >= start. Term must also fit its year through future domain validation. |
| `grade_levels` / GradeLevel | `name_ar/en`, `code`, `position` default 0, `deleted_at?` | UQ(tenant,code). Has groups. No nullable/global curriculum references. |
| `subjects` / Subject | `name_ar/en`, `code`, `position` default 0, `deleted_at?` | UQ(tenant,code). Has groups; a subject may be used at several grade levels through groups. |

Passwords use Laravel's `hashed` cast and are hidden, as are remember tokens and internal credential-version/generated-owner fields. Users protect role, tenant, status and credential state from generic mass assignment. Schema/factory construction supplies these explicitly through trusted model assignment. Factories generate independent random inaccessible passwords; no shared seed password, retrieval endpoint or credentials are printed.

## Groups and attendance

| Table / model | Columns beyond common conventions | Relationships, indexes and boundaries |
| --- | --- | --- |
| `groups` / Group | `school_year_id`, `term_id?`, `grade_level_id`, `subject_id`, `name_ar/en`, `description_ar/en?`, `location?`, `status` active/archived, `deleted_at?` | Tenant-aware academic FKs. The `(tenant,year,term)` FK also prevents a term from another school year in the same tenant. IX(tenant,year,status). Has enrollments/sessions/assessments and task targets. |
| `enrollments` / Enrollment | `group_id`, `student_profile_id`, `joined_at`, `left_at?` | UQ(tenant,group,student); IX(tenant,student,left_at); CHECK left >= joined. Group and student must be in the same tenant. StudentProfile.groups and Group.students expose belongsToMany with tenant/joined/left pivot fields. Rejoining reuses the existing row; history transitions require future auditing. |
| `class_sessions` / ClassSession | `group_id`, `title_ar/en`, `starts_at`, `ends_at`, `location?`, `status` scheduled/completed/cancelled, `cancel_reason?` | CHECK end > start. IX(tenant,starts_at,status), IX(tenant,group,starts_at). Belongs to group; has roster and attendance records. Preserve cancelled sessions instead of deleting history. |
| `session_roster_entries` / SessionRosterEntry | `class_session_id`, `student_profile_id` | UQ(tenant,session,student); IX(tenant,student,session). Explicit snapshot, independent from current enrollment. Both links are tenant-aware. |
| `attendance_records` / AttendanceRecord | `class_session_id`, `student_profile_id`, `status` present/late/absent/excused, `source` manual/qr, `marked_at`, `marked_by_user_id?`, constant `marked_by_user_role=owner`, `marked_by_admin_id?`, `note?` | UQ(tenant,session,student), FK of that natural tuple to the roster; an unrostered student cannot receive attendance. IX(tenant,student,marked_at). Exactly one actor; owner triple FK enforces same tenant and owner role, admin FK is global. Session/student/grader relationships are explicit. Missing row means unmarked. |

No QR payload, camera data or learner image is stored. A future attendance action must authenticate the actor, verify the physical student/session and confirm before writing; these FKs do not turn a QR into authentication.

## Assessments, questions and results

| Table / model | Columns beyond common conventions | Relationships, indexes and boundaries |
| --- | --- | --- |
| `assessments` / Assessment | `group_id`, `supersedes_assessment_id?`, `version` default 1, `title_ar/en`, `instructions_ar/en?`, `mode` online/manual, `status` draft/scheduled/open/closed/archived, `maximum_mark`, `duration_minutes?`, `assessed_on?`, `opens_at?`, `closes_at?`, `published_at?`, `results_published_at?`, `answers_published_at?`, `deleted_at?` | Tenant-aware group and predecessor links. UQ(tenant,id,mode); IX(tenant,group,status,opens_at), IX(tenant,status,closes_at). Positive maximum. Both scheduling timestamps are absent or close > open. Online requires positive duration; manual has no duration. Answer release requires result release and cannot precede it or closing. Has questions, recipients, attempts, results and revisions. |
| `assessment_recipients` / AssessmentRecipient | `assessment_id`, `student_profile_id`, `assigned_at`, `revoked_at?` | UQ(tenant,assessment,student), IX(tenant,student,revoked_at). Explicit eligibility snapshot. Future publication fills this from group membership. |
| `questions` / Question | `assessment_id`, constant `assessment_mode=online`, `type` mcq/true_false/short_answer, `position`, `prompt_ar/en`, `maximum_mark`, `grading_notes?` | Composite FK permits online assessments only. UQ(tenant,assessment,position), unique context/type keys for child FK validation. Positive points. Has options/answers. Grading notes are hidden by default. |
| `question_options` / QuestionOption | `question_id`, `question_type` mcq/true_false, `position`, `label_ar/en`, `is_correct` default false | UQ(tenant,question,position), UQ(tenant,question,id). Question/type FK plus CHECK rejects options for short-answer questions. `is_correct` is hidden by default and must never be included in student question DTOs. |
| `assessment_attempts` / AssessmentAttempt | `assessment_id`, constant `assessment_mode=online`, `student_profile_id`, `attempt_number` default 1, `status` in_progress/submitted/expired/graded, `started_at`, `deadline_at`, `submitted_at?`, `graded_at?` | Online-only assessment FK and recipient tuple FK. UQ(tenant,assessment,student,attempt_number); CHECK attempt_number=1 preserves the established V1 one-attempt rule. Context UQs support answers/results. IX(tenant,student,started_at), IX(tenant,status,deadline_at). CHECK deadline > start and submit >= start. No aggregate score column. Has answers and optional final result. Future retakes require deliberate constraint/policy changes. |
| `attempt_answers` / AttemptAnswer | `assessment_id`, `assessment_attempt_id`, `question_id`, `question_type`, `question_option_id?`, `answer_text?`, `awarded_mark?`, `feedback?`, `revision` default 1, `saved_at`, `graded_at?` | UQ(tenant,attempt,question). Composite FKs enforce same paper for attempt/question, same question type and option ownership. Choice responses allow an option, not text; short answers allow text, not an option. Null response means unanswered; null mark means ungraded. Awarded mark >= 0. Text, marks and feedback are hidden by default; authorized DTOs must explicitly select release-appropriate fields. |
| `assessment_results` / AssessmentResult | `assessment_id`, `assessment_mode`, `student_profile_id`, `assessment_attempt_id?`, `mark`, `feedback?`, `graded_at`, `published_at?`, `graded_by_user_id?`, constant `graded_by_user_role=owner`, `graded_by_admin_id?` | UQ(tenant,assessment,student), IX(tenant,student,published_at). Mode FK agrees with assessment. Recipient FK requires assignment. Online result's four-column attempt FK also matches student; an online result requires an attempt. Manual result forbids an attempt and requires one grader. Online auto-grading permits no human grader, or one owner/admin for manual review. Owner triple FK enforces role/tenant. Mark >= 0. |

An assessment's release timestamp and the student's result release timestamp both gate student visibility, together with authorization and current time. Correct-answer explanation release is independent. Null values never imply a released zero mark. The schema stores scheduling/release information but does not implement timers, autosave, expiry reconciliation, automatic grading, manual review or publication.

The database cannot enforce cross-row sums, maximum-score upper bounds, exactly one correct choice, exactly two true/false options, immutable published content or time-relative eligibility using these row checks alone. Future transactional domain actions must enforce them, verify all short answers are graded before producing a final result, and authorize result/answer release. Version/supersession, assessment revision numbers and archive transitions also need those actions. They are intentionally not presented as completed workflows.

## Tasks, contact and activity

| Table / model | Columns beyond common conventions | Relationships, indexes and boundaries |
| --- | --- | --- |
| `tasks` / Task | `title_ar/en`, `instructions_ar/en`, `status` draft/published/archived, `due_at?`, `published_at?`, `deleted_at?` | IX(tenant,status,due_at). Has target groups and student assignments; no file storage. |
| `task_groups` / TaskGroup | `task_id`, `group_id` | UQ(tenant,task,group), tenant-aware FKs. Source targets for publication; Task.groups and Group.tasks use the pivot with tenant_id. |
| `task_assignments` / TaskAssignment | `task_id`, `student_profile_id`, `assigned_at`, `revoked_at?` | UQ(tenant,task,student), IX(tenant,student,revoked_at). Final recipient snapshot for group and direct assignments, deduplicated despite overlapping groups. Has one submission. |
| `task_submissions` / TaskSubmission | `task_assignment_id`, `body?`, `status` draft/submitted/reviewed, `submitted_at?`, `reviewed_at?`, `feedback?`, `revision` default 1, `reviewed_by_user_id?`, constant `reviewed_by_user_role=owner`, `reviewed_by_admin_id?` | UQ(tenant,assignment). Same-tenant assignment and owner reviewer FKs. No reviewer before review; exactly one owner/admin after review timestamp. Text/feedback are hidden by default. Submission deadlines/revisions/feedback require future authorized actions. |
| `contact_leads` / ContactLead | `name` max120, `mobile` max16, `email?` max254, `inquiry_type` student/teacher/parent/other, `message`, `locale`, `status` new/read/closed, `closed_at?`, `expires_at?`, `deleted_at?` | Required tenant. IX(tenant,status,created_at), IX(expires_at). Matches teacher inquiry UI. Mobile/email/message hidden by default. No relationship to an account and no implicit account-role grant. |
| `platform_contact_leads` / PlatformContactLead | Same inquiry columns, timestamps and soft deletion | Global platform inquiry inbox; **no tenant_id**. IX(status,created_at), IX(expires_at). Required to support `/` inquiries without nullable scoped records. |
| `activity_logs` / ActivityLog | `actor_user_id?`, `actor_admin_id?`, `action` max100, `subject_type?` max64, `subject_id?`, `request_id?` max64, `metadata?` JSON, `occurred_at` | Required tenant. Tenant user actor composite FK or global admin actor; mutually exclusive. Actorless entries require the `system.` action namespace. IX(tenant,occurred_at), IX(subject_type,subject_id). Subject is logical, not a cascading polymorphic ownership relation. Metadata hidden by default. |
| `platform_activity_logs` / PlatformActivityLog | Same event columns except no tenant/user actor columns | Global event stream; **no tenant_id**. Optional admin actor, otherwise `system.` action. IX(occurred_at), IX(subject_type,subject_id). Separate table prevents null-tenant scope ambiguity. |

Logs are not automatically collected by model events. A future append-only/redacting audit writer and authorization must control actions/metadata, avoid credential/full-answer snapshots and restrict corrections/deletion. Inquiry retention/expiry cleanup, audit retention and any eventual purge require an operator-approved policy before real data collection. No birth dates, addresses, national IDs, guardian records, IP/user-agent inventories or analytics are added.

## Models, factories and Vue boundary

```mermaid
erDiagram
    tenants ||--o{ users : isolates
    users ||--o| student_profiles : student_identity
    tenants ||--o{ groups : owns
    student_profiles ||--o{ enrollments : joins
    groups ||--o{ enrollments : includes
    groups ||--o{ class_sessions : schedules
    class_sessions ||--o{ session_roster_entries : snapshots
    student_profiles ||--o{ session_roster_entries : expected
    session_roster_entries ||--o| attendance_records : natural_tuple
    groups ||--o{ assessments : assesses
    assessments ||--o{ assessment_recipients : snapshots
    student_profiles ||--o{ assessment_recipients : assigned
    assessments ||--o{ questions : contains
    questions ||--o{ question_options : choice_options
    assessment_recipients ||--o| assessment_attempts : starts
    assessment_attempts ||--o{ attempt_answers : records
    questions ||--o{ attempt_answers : answered
    assessment_recipients ||--o| assessment_results : final_mark
    assessment_attempts o|--o| assessment_results : online_source
    tasks ||--o{ task_groups : targets
    groups ||--o{ task_groups : receives
    tasks ||--o{ task_assignments : snapshots
    student_profiles ||--o{ task_assignments : assigned
    task_assignments ||--o| task_submissions : submits
```

All tenant models expose `tenant()` and explicit `forTenant(Tenant|int)` query scoping; invalid/unpersisted tenant identifiers are rejected. No global scope pretends to provide authorization. Child relationships use globally unique IDs whose composite database FKs already guarantee tenant agreement; mixed-tenant admin eager loading is supported without a parent-dependent eager-load filter. Callers must scope the root query and later apply Policies, ownership, status and field allowlists. Generic model serialization and `$hidden` are not sufficient authorization.

Many-to-many enrollment/target relationships expose tenant pivot fields. Prefer creating scoped Enrollment/TaskGroup records explicitly; an unscoped pivot `attach` without tenant_id fails rather than inventing tenant context. Role and credential fields must be supplied only by trusted provisioning code, never public mass assignment.

Every concrete model has a Laravel factory. Use `Group::factory()->forTenant($tenant)->create([...parent IDs...])` when assembling an existing workspace; related defaults create tenant-matched parents. Factory `owner()`, `student()`, assessment `manual()`/`published()` and question `trueFalse()`/`shortAnswer()` states cover common fixture shapes. Faker 1.24.1 is a standard **development-only** dependency; no tenancy/RBAC, repository, QR, grading or infrastructure package is installed.

`SampleDataSeeder` requires local/testing and empty identity tables, refusing to overwrite existing accounts. It creates two fictional workspaces, independent owners/admin credentials, equal mobiles/slugs across tenants, multi-group enrollment, session rosters/attendance, all three question types, an online attempt with decimal partial credit, a manual result, multi-group tasks with recipient snapshots, draft text submissions and platform/tenant inquiries/activity. Phones use an unassigned sample country prefix and no messages are sent. Sample accounts have unknown random passwords and must-change flags; this is not production onboarding.

| Current Vue fixture contract | Future database/DTO source |
| --- | --- |
| Teacher workspace/slug | Tenant plus independent owner User; public DTO stays published/allowlisted |
| Student `name`, `initials`, `mobile` | User name_ar/en + mobile; initials derived for display |
| Student slug/reference/profile | StudentProfile; replace masked sample mobile only in authorized private DTOs |
| Student `groupId` | Current UI's single primary sample group; backend has many enrollments, so later DTO/UI work must expose all authorized groups |
| `attendance`, `average`, KPIs | Computed authorized read models; no stored floating aggregates |
| Grade/exam history | Assessment + released own AssessmentResult; decimal strings formatted for display |
| Exam `single_choice` / `true_false` | Explicit adapter for schema `mcq` / `true_false`; short-answer UI/manual-review screens remain a later task |
| Lessons, tasks and activity | ClassSession, Task/TaskAssignment/TaskSubmission and scoped ActivityLog; no direct model dumping |

No frontend file or mock form was connected to the database in this stage. `/demo/*` remains fictional, local/testing-only and non-cacheable. Public marketing stays config-backed. There are no real student/private management routes or mutation APIs yet.

## Reproducible verification

Use supported PHP (the workstation's `.tools/php/php.exe` is PHP 8.4) and MySQL 8.4. Do not use XAMPP MariaDB as a substitute for target verification. Ordinary frontend HTTP tests remain database-free.

```powershell
# Supply credentials for a dedicated verification server/user, never paste secrets into source.
$env:SCHEMA_TEST_HOST = '127.0.0.1'
$env:SCHEMA_TEST_PORT = '33070'
$env:SCHEMA_TEST_USER = 'your_verifier_user'
# Set SCHEMA_TEST_PASSWORD securely in your terminal/environment.
& '.tools/php/php.exe' scripts/verify-schema.php
```

The verifier creates a unique `othtas_schema_test_*` database without `IF NOT EXISTS`, supplies its own test configuration, migrates/seeds, rolls back all four migrations, rebuilds/reseeds and runs the MySQL PHPUnit suite. It refuses cached application configuration. It drops only the database it successfully created itself, on success or failure; `--keep` retains that disposable database for inspection. It does not use the application's configured database/credentials. Grant the verifier only permission for its disposable schema prefix.

The MySQL suite is opt-in via `RUN_MYSQL_SCHEMA_TESTS=1` and additionally refuses a non-prefixed database. It verifies composite FKs/non-null tenant boundaries/InnoDB/DECIMAL metadata, independent accounts, permanent uniqueness, reserved/malformed identifiers, owner and profile roles, cross-year/cross-tenant references, roster/actor restrictions, question/option/paper ownership, duplicate attempts/results/attendance/tasks, manual-vs-online consistency, multi-group relations/eager loading, hidden fields, deletion restrictions and every factory. Each test rolls back its own transaction. Default `artisan test` skips this suite unless explicitly configured; use the verifier for real schema evidence.

Completed verification: MySQL **8.4.13**, fresh migrate/seed → full rollback → migrate/seed pass; **14 database tests / 261 assertions pass**. The portable test server was initialized in ignored `.tools` on loopback port 33070, independently of XAMPP and existing application databases. No SQLite stand-in, application-database refresh or production sample seeding was used.

Existing database-free HTTP tests also pass: **14 tests / 402 assertions**. Pint, Composer validation/platform requirements, frontend formatting/lint/TypeScript and production build pass. Composer reported no security advisories after adding Faker. No browser UI behavior changed in this schema task, so its prior visual/interaction suite was not needlessly repeated. The isolated MySQL server was shut down after verification; its disposable database, temporary data directory, downloaded archives and generated test credentials were removed. The portable runtime remains ignored local tooling, not a hosting or repository dependency.

Primary references: [Laravel factories](https://laravel.com/framework/docs/13.x/eloquent-factories), [MySQL Windows installation](https://dev.mysql.com/doc/refman/8.4/en/windows-installation.html), [MySQL data-directory initialization](https://dev.mysql.com/doc/refman/8.4/en/data-directory-initialization.html). Installed Laravel source/lockfiles define the exact framework behavior used here.
