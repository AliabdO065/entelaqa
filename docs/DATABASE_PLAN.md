# Database plan

2026-12-22 extension: [WORKSPACE_DELEGATES.md](WORKSPACE_DELEGATES.md) defines one canonical primary owner plus one independent, platform-admin-created full-permission workspace delegate. Both use owner module permissions; canonical identity, tenant isolation, actor audit IDs, platform-only configuration and restricted assistant roles remain distinct. This supersedes historical wording that only one owner-role login can exist.

Current implementation (2026-12-04): optional assistant accounts and per-teacher student/educational isolation are documented in [TEACHER_TEAM.md](TEACHER_TEAM.md). This supersedes earlier one-teacher-only/proposal wording; the single owner, separate admin guard and one-database boundaries remain.


Migration 000020 adds nullable `portfolios.team` JSON for bounded public presentation cards (not account memberships). See [PORTFOLIO_AND_PROGRESS_UX.md](PORTFOLIO_AND_PROGRESS_UX.md) for allowlists, image gates and retention.

Private workspace file library: migration 000019 adds tenant-owned `learning_resources`, composite uploader FK, size/actor checks, permanent private storage paths and archive history. See [LEARNING_RESOURCES.md](LEARNING_RESOURCES.md). Future assistant teachers are a proposal only in [TEACHER_TEAM_PLAN_AR.md](TEACHER_TEAM_PLAN_AR.md).

Finance extension, 2026-12-03: migration 000018 adds student_fee_plans, student_fee_charges, finance_entries, finance_allocations and the separate global platform_finance_entries. Amounts use DECIMAL(12,2), tenant/student/type composite FKs, restrictive history relationships, permanent source/request uniqueness, generated current-plan uniqueness and indexed date/student reports. Private descriptions/reasons are encrypted. No existing account or educational rows are rewritten. Exact columns, keys, relationships and accounting rules are in [FINANCE.md](FINANCE.md).

Migration 000017 adds tenant-owned `portfolios` and globally unique `portfolio_handles` reservations with composite tenant/user and tenant/portfolio FKs. No educational/account columns change. Full columns/indexes/publication boundaries: [PERSONAL_PORTFOLIOS.md](PERSONAL_PORTFOLIOS.md).

Implementation extension (2026-11-18): migration 000016 adds private community polls/options/votes and weekly challenge submissions/reviews. See [POLLS_AND_WEEKLY_CHALLENGES.md](POLLS_AND_WEEKLY_CHALLENGES.md) for the exact columns, indexes, composite tenant/type foreign keys and preservation rules. These are workspace-owned records, separate from assessments, attendance and task progress.

Migration 000015 adds tenant-owned `community_posts` and unique per-post/student `community_responses`, restricted composite FKs, author constraints and feed/count indexes. Exact columns, lifecycle/capacity rules and rollback safeguards are in [COMMUNITY.md](COMMUNITY.md).

2026-11-17: migration 000014 adds identifier-first non-unique indexes for platform directory mobile/username/student-slug lookups; tenant-first uniqueness and all relationships remain unchanged. See [SCALABILITY_IMPROVEMENTS.md](SCALABILITY_IMPROVEMENTS.md).

2026-11-10 additive change: tenant `users` now has non-null ASCII `username VARCHAR(32)`, unique `(tenant_id, username)` including archived rows, and a lowercase format CHECK. Migration 000013 backfills identifiers without changing credentials or relationships. No username column is added to `platform_admins`. Exact columns, rollout and boundaries are in [PHONE_AND_USERNAME_LOGIN.md](PHONE_AND_USERNAME_LOGIN.md).

Final audit update (2026-11-09): [STAGE_COMPLETION_MATRIX.md](STAGE_COMPLETION_MATRIX.md) and [FINAL_ARCHITECTURE_SUMMARY.md](FINAL_ARCHITECTURE_SUMMARY.md) are the current implementation inventory. Older milestone/future-tense statements below are historical and do not override the delivered domain contracts. Deployment and remaining environment gates are in [DEPLOYMENT.md](DEPLOYMENT.md) and [OUTSTANDING_ISSUES.md](OUTSTANDING_ISSUES.md).

Public marketing and contact are now connected to the database. [PUBLIC_CONTACT_AND_SETTINGS.md](PUBLIC_CONTACT_AND_SETTINGS.md) is the current contract for public submissions, anti-spam, separate platform/tenant inboxes, encrypted staff notes, editable bilingual site/teacher branding, controlled photos and SEO. It supersedes historical mock-contact/config-only content notes below. Public signup remains disabled.

Migration `000010` adds task descriptions/priority/edit revision, per-assignment progress/revision/completion timestamps and tenant-bound `task_assignment_changes`. Existing task group/recipient/submission tables remain; no status history is inferred from legacy submissions. See [STUDENT_PORTAL_AND_TASKS.md](STUDENT_PORTAL_AND_TASKS.md) for exact columns, constraints, relationships, snapshot boundaries and the connected dashboard query rules.

Assessment workflows add migration `000009`: configurable attempt limits, edit/save revisions, a generated one-active-attempt unique key and normalized `assessment_groups`. Existing questions, recipients, attempts, answers and final results are reused. See [ASSESSMENTS.md](ASSESSMENTS.md) for columns, tenant-aware constraints, immutable publication, exact scoring and best-attempt rules; these supersede earlier one-attempt/deferred-workflow notes.

QR attendance adds migration `000008`: `student_cards` with one active opaque identifier per profile, session attendance windows, attendance revisions and actor-attributed `attendance_changes`. See [QR_ATTENDANCE.md](QR_ATTENDANCE.md) for exact columns, constraints, indexes, relationships and upgrade behavior. This supersedes deferred attendance/card workflow notes below.

Academic organization adds migration `000007`: group teacher/capacity, recurring `group_schedules`, session occurrence/timezone/teacher snapshots and roster withdrawal markers. See [ACADEMIC_ORGANIZATION.md](ACADEMIC_ORGANIZATION.md) for columns, composite constraints, indexes, shared enrollment invariants and current recurrence behavior; these supersede deferred weekly-schedule notes below.

Student management adds migration `000006`, private/encrypted optional profile fields, a composite grade-level reference and permanent tenant-specific `student_slugs` reservations. See [STUDENT_MANAGEMENT.md](STUDENT_MANAGEMENT.md) for the current schema and transaction-safe CSV protocol, which replaces the deferred import-table proposal for bounded V1 imports.

Teacher management adds one migration, nullable teacher email/profile/media columns and the required-tenant `tenant_slugs` reservation registry. See [WORKSPACE_MANAGEMENT.md](WORKSPACE_MANAGEMENT.md) for the implemented schema, indexes, backfill and lifecycle boundaries; these extend the original schema and supersede immutable teacher slugs.

Implementation update (2026-11-07): migrations, models, relationships and factories now exist and have been verified on MySQL 8.4.13. The current authoritative table/column/index inventory is [SCHEMA_IMPLEMENTATION.md](SCHEMA_IMPLEMENTATION.md). One MySQL database contains all tenants; no database per teacher.

The original proposal below is retained as planning history. The subsequent schema request supersedes its names and assessment structure: `accounts` → `users`, `students` → `student_profiles`, `group_memberships` → `enrollments`, `classroom_sessions` → `class_sessions`. Manual/online papers share `assessments`; results are authoritative in `assessment_results`, attempts and answers remain separate. Short answers now require manual grading. Published revisions are separate assessment snapshots linked by `supersedes_assessment_id`. Global admin identity remains in `platform_admins`. To meet the stricter non-null tenant rule, platform leads/activity are separate global tables instead of null-tenant rows. Weekly recurrence, imports and framework database infrastructure tables remain deferred. Do not implement the obsolete table lists below alongside the current schema.

## Conventions and tenant constraints

- Unless stated otherwise, each table has `id BIGINT UNSIGNED PK`, `created_at` and `updated_at` UTC timestamps. `?` means nullable. All IDs/FKs below are unsigned BIGINT, all scores are `DECIMAL(8,2)`, counters are unsigned integers, and boolean columns are non-null with explicit defaults.
- Every tenant-owned table has non-null `tenant_id -> tenants.id`, an index beginning with `tenant_id`, and `UNIQUE(tenant_id,id)` for composite references. All child references to tenant-owned parents are composite `(tenant_id,parent_id) -> parent(tenant_id,id)`, including link tables, actors and private assessment relationships. Do not use independent tenant and parent FKs as a substitute.
- Global tables: `platform_admins`, `platform_pages`, `tenants`, infrastructure tables, and the explicitly mixed-scope `contact_inquiries` and `audit_events`. No educational table permits a null tenant.
- Status/role values use bounded `VARCHAR(32)` plus backed PHP enums and CHECK constraints where appropriate. No free-form role or mass-assigned tenant. Required text is `VARCHAR(255)` unless marked TEXT/JSON. Slugs use ASCII binary collation, canonical lowercase and length 3-64; normalized phones use `VARCHAR(16)` with binary comparison.
- `deleted_at?` denotes Laravel soft deletion. Do not include `deleted_at` in slug/phone unique keys: MySQL permits multiple nulls and would not enforce live uniqueness as intended. V1 keeps identifiers reserved after archive/deletion.
- Restrict parent deletion with FKs; do not cascade tenant/account deletion into educational history. Lifecycle changes use transactions and audits. Pure join cleanup may be explicit, but no destructive deletion endpoints in V1.
- State transitions, score bounds, owner counts, question correctness and roster eligibility need domain validation in addition to database constraints. Constraint names must be explicit and short enough for MySQL's identifier limit.

## Tenancy, identities and public site

| Entity | Columns beyond conventions | Keys and relationships |
| --- | --- | --- |
| `tenants` | `slug VARCHAR(64)`, `name_ar`, `name_en`, `bio_ar TEXT?`, `bio_en TEXT?`, `public_contact_phone?`, `timezone VARCHAR(64)` default `Africa/Cairo`, `default_locale CHAR(2)` default `ar`, `status` active/suspended/archived, `published_at?`, `deleted_at?` | UQ slug permanently; IX(status,published_at). Public contact is explicit opt-in data, never taken automatically from owner login phone. |
| `platform_admins` | `name`, `phone_normalized`, `password VARCHAR(255)`, `status`, `locale CHAR(2)`, `appearance` light/dark default light, `must_change_password BOOL`, `auth_version INT` default 1, `password_changed_at?`, `remember_token VARCHAR(100)?`, `last_login_at?`, `deleted_at?` | UQ phone permanently; separate authenticatable model/provider. No tenant_id. |
| `accounts` | `tenant_id`, `name`, `phone_normalized`, `password VARCHAR(255)`, `role` owner/student, `status` active/suspended/archived, `locale CHAR(2)`, `appearance` light/dark default light, `must_change_password BOOL`, `auth_version INT` default 1, `password_changed_at?`, `remember_token VARCHAR(100)?`, `last_login_at?`, `deleted_at?`, generated `owner_tenant_key BIGINT?` | UQ(tenant_id,phone_normalized); IX(tenant_id,role,status). Generated key is tenant_id only for non-deleted role=owner, otherwise NULL; UQ(owner_tenant_key) enforces at most one undeleted owner. Provision service enforces at least one and disallows deleting/demoting owner in V1. |
| `students` | `tenant_id`, `account_id`, `slug VARCHAR(64)`, `internal_reference VARCHAR(64)?`, `teacher_notes TEXT?`, `deleted_at?` | UQ(tenant_id,account_id), UQ(tenant_id,slug), UQ(tenant_id,internal_reference). Account must have student role, checked transactionally. Notes excluded from student responses. |
| `platform_pages` | `key VARCHAR(64)`, `title_ar`, `title_en`, `body_ar TEXT`, `body_en TEXT`, `published_at?` | UQ key; global marketing content; escaped text/structured presentation, no arbitrary HTML. |
| `contact_inquiries` | `tenant_id?`, `name`, `phone_normalized VARCHAR(16)`, `email?`, `inquiry_type` student/teacher/parent/other, `message TEXT`, `locale CHAR(2)`, `status` new/read/closed, `closed_at?`, `expires_at?` | Future backend schema, not implemented by the public-form task. Required mobile/type follow the updated UI scope. FK tenant when set; IX(tenant_id,status,created_at), IX(expires_at). Null tenant means platform inquiry, visible only to admin. Tenant owners see matching non-null tenant only. Inquiry type is not an account role; no student/account relation. |

The initial seed/provision action creates one admin, one tenant and one independent owner account with distinct password hashes; it never copies a credential hash between identities. Student profile and account creation/archive are atomic. Archiving reserves phone and slug; restore the existing identity rather than silently reassigning its history.

## Groups, schedules and classroom attendance

| Entity | Columns beyond conventions | Keys and relationships |
| --- | --- | --- |
| `groups` | `tenant_id`, `name_ar`, `name_en`, `description TEXT?`, `status`, `deleted_at?` | IX(tenant_id,status); names need not be unique. |
| `group_memberships` | `tenant_id`, `group_id`, `student_id`, `joined_at`, `left_at?` | UQ(tenant_id,group_id,student_id); IX(tenant_id,student_id,left_at). A rejoin reactivates the same row; audit preserves transitions. |
| `schedule_rules` | `tenant_id`, `group_id`, `weekday TINYINT` ISO 1-7, `local_start TIME`, `local_end TIME`, `effective_from DATE`, `effective_until DATE?`, `location?`, `status`, `deleted_at?` | IX(tenant_id,group_id,status); CHECK weekday bounds, end after start and valid date range. V1 overnight lessons require explicit dated sessions. |
| `classroom_sessions` | `tenant_id`, `group_id`, `schedule_rule_id?`, `source_local_date DATE?`, `starts_at`, `ends_at`, `location?`, `status` scheduled/completed/cancelled, `cancel_reason TEXT?` | UQ(tenant_id,schedule_rule_id,source_local_date) prevents duplicate generation; null rule permits ad hoc sessions. IX(tenant_id,starts_at,status), IX(tenant_id,group_id,starts_at); CHECK ends_at > starts_at. |
| `session_roster_entries` | `tenant_id`, `classroom_session_id`, `student_id` | UQ(tenant_id,classroom_session_id,student_id); IX(tenant_id,student_id,classroom_session_id). Snapshot active membership at session creation; explicit audited additions allowed. |
| `attendance_records` | `tenant_id`, `session_roster_entry_id`, `status` present/absent/late/excused, `marked_at`, `marked_by_account_id?`, `marked_by_admin_id?`, `source` manual/qr, `note TEXT?` | UQ(tenant_id,session_roster_entry_id). Tenant actor composite FK; admin actor global FK; exactly one actor required via CHECK. Student and session derived from roster, no duplicate independent references. |

Store real session times as UTC; schedules are local rules interpreted in the tenant timezone. Do not change historical sessions when a rule or tenant timezone changes. Confirm DST gaps/ambiguities during generation. Cancellation preserves roster/attendance history. Absence is an explicit record, not a missing row.

## Manual grades and tasks

| Entity | Columns beyond conventions | Keys and relationships |
| --- | --- | --- |
| `grade_items` | `tenant_id`, `group_id`, `title_ar`, `title_en`, `max_score DECIMAL(8,2)`, `assessed_on DATE`, `released_at?`, `status`, `deleted_at?` | IX(tenant_id,group_id,assessed_on); CHECK max_score > 0. Published items cannot reduce max below existing scores. |
| `manual_grades` | `tenant_id`, `grade_item_id`, `student_id`, `score DECIMAL(8,2)`, `feedback TEXT?`, `recorded_by_account_id?`, `recorded_by_admin_id?` | UQ(tenant_id,grade_item_id,student_id); IX(tenant_id,student_id,grade_item_id). CHECK score >= 0; action checks score <= item's maximum and student eligibility. Exactly one actor; revisions audited. |
| `tasks` | `tenant_id`, `title_ar`, `title_en`, `instructions_ar TEXT`, `instructions_en TEXT`, `due_at?`, `published_at?`, `status`, `deleted_at?` | IX(tenant_id,status,due_at). Lock published instructions/due date or audit explicit revisions. |
| `task_groups` | `tenant_id`, `task_id`, `group_id` | UQ(tenant_id,task_id,group_id). Group sources for recipient snapshot. |
| `task_recipients` | `tenant_id`, `task_id`, `student_id`, `assigned_at`, `revoked_at?` | UQ(tenant_id,task_id,student_id); IX(tenant_id,student_id,revoked_at). One recipient despite overlapping groups. |
| `task_submissions` | `tenant_id`, `task_recipient_id`, `body TEXT?`, `submitted_at?`, `status` draft/submitted/reviewed, `feedback TEXT?`, `reviewed_at?`, `reviewed_by_account_id?`, `reviewed_by_admin_id?`, `revision INT` | UQ(tenant_id,task_recipient_id). Reviewer is exactly one actor once reviewed; CHECK allows neither before review. Text only, no file table in V1. |

Manual grade eligibility is active membership on first entry; an existing grade survives withdrawal. Student queries require the grade item's release and own student ID. Task recipients are snapshotted on publication, not inferred from today's membership. Students can edit drafts before due time; submitted responses are final in V1. Late submission requires an explicit future policy rather than client-side bypass.

## Online exams

| Entity | Columns beyond conventions | Keys and relationships |
| --- | --- | --- |
| `exams` | `tenant_id`, `title_ar`, `title_en`, `status`, `deleted_at?` | IX(tenant_id,status); stable container for versions. |
| `exam_versions` | `tenant_id`, `exam_id`, `version_number INT`, `instructions_ar TEXT`, `instructions_en TEXT`, `duration_minutes INT`, `total_points DECIMAL(8,2)`, `published_at?` | UQ(tenant_id,exam_id,version_number). Positive duration/points. Published version and its questions/options cannot be edited or deleted. |
| `exam_questions` | `tenant_id`, `exam_version_id`, `position INT`, `type` single_choice/true_false, `prompt_ar TEXT`, `prompt_en TEXT`, `points DECIMAL(8,2)` | UQ(tenant_id,exam_version_id,position); CHECK points > 0. Publish action verifies question totals match version total. |
| `exam_options` | `tenant_id`, `exam_question_id`, `position INT`, `label_ar TEXT`, `label_en TEXT`, `is_correct BOOL` | UQ(tenant_id,exam_question_id,position). Exactly one correct option per question, exactly two for true/false, enforced at publish. `is_correct` always private. Add UQ(tenant_id,exam_question_id,id) for answer option FK. |
| `exam_assignments` | `tenant_id`, `exam_version_id`, `opens_at`, `closes_at`, `results_released_at?`, `answers_released_at?`, `status` scheduled/open/closed/cancelled | IX(tenant_id,status,closes_at); CHECK closes_at > opens_at. Version must be published. Answer release cannot precede results release or closing time. |
| `exam_assignment_groups` | `tenant_id`, `exam_assignment_id`, `group_id` | UQ(tenant_id,exam_assignment_id,group_id). Source groups, separate from recipients. |
| `exam_recipients` | `tenant_id`, `exam_assignment_id`, `student_id`, `assigned_at`, `revoked_at?` | UQ(tenant_id,exam_assignment_id,student_id); IX(tenant_id,student_id,revoked_at). Immutable recipient identity; audited revocation allowed. |
| `exam_attempts` | `tenant_id`, `exam_recipient_id`, `started_at`, `deadline_at`, `submitted_at?`, `status` in_progress/submitted/expired, `score DECIMAL(8,2)?`, `graded_at?` | UQ(tenant_id,exam_recipient_id) enforces one attempt; IX(tenant_id,status,deadline_at). Positive time window and nonnegative score; score bounded by version total in action. |
| `exam_answers` | `tenant_id`, `exam_attempt_id`, `exam_question_id`, `selected_option_id?`, `revision INT`, `saved_at`, `awarded_points DECIMAL(8,2)?` | UQ(tenant_id,exam_attempt_id,exam_question_id). FK(tenant_id,exam_question_id,selected_option_id) -> options(tenant_id,exam_question_id,id). Action verifies question's version equals assignment version; same-tenant FK alone does not ensure that. |

No client-supplied scores, keys, deadlines or completion times are authoritative. Null option means unanswered. Finalization locks attempt, reads saved answers, assigns points and writes final score exactly once. Only allowlisted question/option fields reach students. Correctness, awarded points and aggregate score remain hidden until release. Cancelled/revoked assignments block further student mutation, preserving attempts for staff review. Published data and submitted answers are append-preserving; corrections require an audited later workflow, not silent edits.

## Audit, imports and infrastructure

| Entity | Columns beyond conventions | Keys and relationships |
| --- | --- | --- |
| `audit_events` | `tenant_id?`, `actor_account_id?`, `actor_admin_id?`, `action VARCHAR(100)`, `subject_type VARCHAR(64)`, `subject_id?`, `changes JSON?`, `request_id VARCHAR(64)?`, `occurred_at` | IX(tenant_id,occurred_at), IX(subject_type,subject_id). Exactly one actor for interactive actions; allow neither only for enumerated system actions. Account actor requires non-null matching tenant composite FK. Admin actor global FK. Subject reference intentionally logical, not cascading. No passwords/tokens/full submissions in changes. Append-only, no updated_at. |
| `import_batches` | `tenant_id`, `initiated_by_account_id?`, `initiated_by_admin_id?`, `private_path?`, `status` preview/queued/running/completed/failed, `row_count INT`, `success_count INT`, `failure_count INT`, `expires_at`, `completed_at?` | IX(tenant_id,status,created_at), IX(expires_at); exactly one initiator. All imports have one immutable target tenant. |
| `import_rows` | `tenant_id`, `import_batch_id`, `row_number INT`, `validated_payload JSON?`, `status` pending/imported/rejected, `error_codes JSON?`, `student_id?` | UQ(tenant_id,import_batch_id,row_number). Payload contains minimal validated profile fields, no passwords. Lock each row to prevent replay; redact/remove payload on retention expiry. |
| Laravel infrastructure | Standard database sessions, jobs, job_batches, failed_jobs, cache and cache_locks schemas as required by chosen drivers | Global infrastructure, never queried directly by tenant screens. Session payload contains guard identity/version; enforce current status/auth_version each request. Job failures must not contain secrets or raw CSV. No default email-keyed password_reset_tokens table needed for V1. |

Imported accounts require separately generated credentials; no insecure default password. A phone collision is a row error, never an implicit update to an existing student. CSV storage and previews expire; cleanup runs by scheduler. Framework queue tables are not a substitute for per-tenant import ownership records.

## Query and migration review gates

1. Create global/tenant tables first, then accounts/students, groups, assessments, operational tables and composite FKs in dependency order. Document generated-column SQL for the owner constraint.
2. Test same phone across tenants, duplicate phone within a tenant, same student slug across tenants, reserved slug rejection, archived identifier reservation and one-owner constraint on target MySQL.
3. Attempt every cross-tenant FK insertion, cross-version answer, wrong-role student profile and duplicate submission/attendance/import operation. Some must fail at DB level; domain-only invariants must fail through validated actions.
4. Query plans should use tenant-leading indexes for student timelines, upcoming sessions, outstanding tasks and exams. Paginate; avoid unbounded eager loading. Add indexes from measured queries, not speculative indexing of all fields.
5. No purge migration/cascading deletes without an approved retention and restore plan. Audit and backups remain sensitive after archival.


## December 2026 interaction update

See [Live filters and profile editing](LIVE_FILTERS_AND_PROFILE_UX.md) for the current shared filter/navigation contract, full-page platform marketing editor, optional student interests and additive migration 000022. Existing authorization and publication boundaries remain unchanged.

## Reports, own salary and meetings (2026-12-15)

See [ACADEMY_REPORTS_SALARIES_MEETINGS.md](ACADEMY_REPORTS_SALARIES_MEETINGS.md) for the additive schema, private reports/guardian boundaries, optional encrypted lesson links and owner-managed salary calculation/confirmed cash recording. An assistant can view only their own salary through the dedicated payroll path; general finance/team access remains denied. This supersedes historical exclusions only for these explicitly implemented modules.
