# Optional workspace teaching team

2026-12-22 extension: [WORKSPACE_DELEGATES.md](WORKSPACE_DELEGATES.md) defines one canonical primary owner plus one independent, platform-admin-created full-permission workspace delegate. Both use owner module permissions; canonical identity, tenant isolation, actor audit IDs, platform-only configuration and restricted assistant roles remain distinct. This supersedes historical wording that only one owner-role login can exist.

Implementation date: 2026-12-04. This supersedes the proposal-only status in TEACHER_TEAM_PLAN_AR.md. The existing single workspace/database remains intact. Exactly one owner remains enforced by the generated unique owner key. Independent assistant accounts use the new fixed `instructor` role; they are not additional tenants or platform administrators.

## Permissions and operation

The owner opens **Teaching team** at `/{teacherSlug}/teachers`, explicitly enables the optional feature, creates independent accounts, assigns students, edits identifiers, suspends/reactivates or archives/restores members, and resets passwords after checking the owner's current password. Phone/username uniqueness includes archived users in the same tenant. Role, tenant and password inputs are prohibited. Accounts get random initial passwords, secure hashes, one-time private JSON credential distribution and mandatory first-login change. Identifier/status/password changes increment the account version and revoke previous sessions. Disabling the whole team revokes assistant sessions; owner/student accounts continue normally.

Assistants use the existing tenant mobile/username login and get a scoped dashboard. They can create/update/archive/restore their own students, import CSV, reset their students' credentials, manage their own groups and schedules, dated lessons, roster-confirmed attendance and cards, assessments/manual grades/reviews/reports, individual/group tasks and private learning files. Student task completion remains the student's action. Shared academic definitions are readable but only the owner/admin edits them. Finance, inquiries, workspace branding/settings, team management and the workspace-wide community board remain denied to assistants, including direct requests. No configurable RBAC package, extra service or impersonation is added.

The owner retains every student's educational/financial history; the separate platform administrator retains explicit tenant management. No existing account/password/slug is renamed or reset. No assistant is automatically created, enabled or published. Existing portfolio team cards remain independent presentation content: creating a login account never silently publishes a name/photo/contact.

## Responsibility and history

Platform administration also exposes this team screen at `/admin/tenants/{adminTenant}/teachers`, linked from the workspace overview. TeamPolicy requires the separate active administrator guard and explicit tenant; audit records name the administrator without signing into the web guard. Suspended/archived workspaces are read-only.

After a transfer, an assessment/task containing recipients outside an instructor's current responsibility becomes owner/admin-managed history. An instructor cannot close/archive/release a mixed-history item using a filtered subset of attempts or assignments. Student access to their own published assignment remains unchanged; the owner handles any remaining review.

One responsible teacher is stored per student. Existing students, assessments and tasks are backfilled to their workspace owner. New instructor-created records are assigned to that instructor. Groups and sessions retain their existing teacher fields with expanded owner/instructor type checks. A group's current students must have the same responsible teacher. The owner can manage every instructor's educational work; assistants cannot choose another teacher ID or assign another instructor's students.

Transferring a student is a confirmed, tenant-locked owner operation with an expected previous teacher check. Current enrollments close and future rosters are withdrawn through ManageEnrollments; historical accounts, grades, attempts, attendance, assignments and cards are retained. The new teacher enrolls the student in their groups. Old work owned by the previous teacher remains in owner/admin history; transfer does not grant access to the previous teacher's whole exam/task/group. The previous instructor immediately loses the student's profile, photo, QR and educational access. Published targets/content remain immutable. Account suspension does not transfer responsibility automatically.

## Isolation and concurrency

InstructorAccess adds explicit actor scoping to `forTenant`, with a supplementary model scope for relationship/eager-load/count queries. This does not replace route tenant resolution, Policies or nested bindings. Student, group, session, assessment and task Policies verify record responsibility; educational actions recheck target student/group IDs and fresh actors inside existing tenant locks. Assistant session versions are revalidated inside those locks. Unknown tenant-model tables fail closed for assistants. The identity middleware also denies unsupported module routes. Neither aggregate counts nor downloads/CSV exports bypass the boundary.

Student-dependent records require the instructor's assigned student; session/exam/task-dependent records also require the matching instructor-owned parent. The existing exclusive staff/tenant locks and student exam lock ordering remain. Session identity state is refreshed before authorization, preventing cached stale actors from surviving reset/suspension. Billing-plan termination on student archival remains an internal tenant-locked lifecycle side effect returning no financial data to assistants.

## Schema: additive migration 000021

| Table | Change |
| --- | --- |
| tenants | `team_enabled BOOLEAN NOT NULL DEFAULT false` |
| users | role CHECK adds instructor; one-owner generated uniqueness unchanged |
| student_profiles, assessments, tasks | nullable `assigned_teacher_user_id BIGINT UNSIGNED`, `assigned_teacher_user_role VARCHAR(32)`; composite tenant/id/role FK to users, restrictive deletion, owner/instructor paired-value CHECK, tenant/teacher/id index; existing owner backfill |
| groups, class_sessions | existing teacher role CHECK expands to owner/instructor; composite type FK retained |
| attendance_records, assessment_results, attendance_changes | existing staff actor role CHECK expands to owner/instructor; composite actor FK retained |
| learning_resources | nullable `audience_teacher_user_id`, restrictive tenant-aware user FK and tenant/audience/id index |

Nullable assignment handles legacy/orphan test fixtures without inventing accounts; authorized production creation assigns a responsible teacher. Cross-tenant or student-role assignment cannot satisfy the composite FK/type checks. Rollback refuses while any retained instructor account exists, including archived accounts, before removing anything. Application databases must never be reset to test this change.

Management uploads choose their audience (see LEARNING_RESOURCES.md, 2026-12-24/25: a teacher's students, a group, chosen students or the whole workspace). Instructor uploads are visible only to that instructor, the owner/admin, and students currently assigned to that instructor. Download and list use the same server audience predicate; students cannot upload. The whole-workspace storage quota remains checked under the tenant lock, including archived files, independently of the instructor's visible subset.

## Verification and operator steps

Shared-classroom availability checks deliberately inspect tenant-bound scheduling metadata across instructors and return only a generic conflict. Different teachers in different rooms may overlap. Owners can edit a historical group's details while retaining its inactive teacher, without reactivating that account; new assignments still require an active teacher.

Validation: 223 MySQL tests / 3,529 assertions; 28 database-free frontend tests / 436 assertions; Pint, TypeScript, ESLint, Prettier and production build passed. Chrome checks covered owner/instructor pages, Arabic/English, light/dark, widths 320/390/768/1440, mobile dialog submit visibility/Escape, and cross-student/finance denials without JavaScript errors. Migration upgrade/down/upgrade and occupied owner backfill were checked on owned disposable schemas. The local additive migration preserved account credential snapshots and educational row counts and left every workspace's team disabled by default. No production deployment or sample assistant seeding occurred.

TeacherTeamTest covers independent credentials, role injection/duplicates, own/other student directories/profile/cards, blocked modules, cross-tenant reads, bulk archive rollback, transfers and stale transfers, session revocation, educational workflows and resource audiences. Existing domain suites remain required. Use a disposable prefixed MySQL database for migration/rollback, FK and occupied-data backfill checks.

1. Open your teacher dashboard → Teaching team → enable.
2. Add a teacher; copy the one-time credentials privately. They change their password on first login.
3. Select students and the responsible teacher, review the transfer warning and confirm.
4. Add that teacher's groups and enroll only their assigned students; the assistant can then manage their educational work.
5. Test in a separate browser/private window: their own students work; another teacher's URLs, finance and team management are denied.
6. Public team cards are still edited separately in the portfolio; account creation does not publish personal data.

## Reports, own salary and meetings (2026-12-15)

See [ACADEMY_REPORTS_SALARIES_MEETINGS.md](ACADEMY_REPORTS_SALARIES_MEETINGS.md) for the additive schema, private reports/guardian boundaries, optional encrypted lesson links and owner-managed salary calculation/confirmed cash recording. An assistant can view only their own salary through the dedicated payroll path; general finance/team access remains denied. This supersedes historical exclusions only for these explicitly implemented modules.

2026-12-19 update: platform administrators alone activate/deactivate the optional team in workspace editing. Owners manage assistants only after activation; they cannot change the enable flag. Salary arrangements are edited inside assistant editing; payroll approval/history remains separate. See WORKSPACE_UX_AND_ACCESS.md.

## Enrollment and responsible teacher (2026-12-24)

Owner report: "problem assigning a student to a group". When a student's responsible teacher differs from the group's teacher, `ManageEnrollments` now resolves it as follows:

- The canonical owner and the workspace delegate are both management accounts and count as one teacher. A student held by either can join a group taught by either, with no change. This previously failed with the "transfer through Team" message, even when teams were disabled.
- A management-held student joining an instructor's group, with no current enrollment under another teacher, moves to that instructor in the same locked transaction. This is the documented "transfer, then enroll" flow done in one step. History, grades and attendance are untouched.
- Any other mismatch still fails with `team.enrollment_teacher`. An instructor's student is never silently moved to another teacher, and a student still enrolled under management needs an explicit, confirmed Team transfer.
