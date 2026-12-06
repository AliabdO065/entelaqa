# Implementation plan

Final audit update (2026-11-09): [STAGE_COMPLETION_MATRIX.md](STAGE_COMPLETION_MATRIX.md) and [FINAL_ARCHITECTURE_SUMMARY.md](FINAL_ARCHITECTURE_SUMMARY.md) are the current implementation inventory. Older milestone/future-tense statements below are historical and do not override the delivered domain contracts. Deployment and remaining environment gates are in [DEPLOYMENT.md](DEPLOYMENT.md) and [OUTSTANDING_ISSUES.md](OUTSTANDING_ISSUES.md).

Public marketing and contact are now connected to the database. [PUBLIC_CONTACT_AND_SETTINGS.md](PUBLIC_CONTACT_AND_SETTINGS.md) is the current contract for public submissions, anti-spam, separate platform/tenant inboxes, encrypted staff notes, editable bilingual site/teacher branding, controlled photos and SEO. It supersedes historical mock-contact/config-only content notes below. Public signup remains disabled.

Student dashboard and task management are delivered: private learning summaries, weighted released performance, own exams/lessons/attendance/card/account links, group/individual task creation, durable assignment snapshots, student progress and staff completion/history views. [STUDENT_PORTAL_AND_TASKS.md](STUDENT_PORTAL_AND_TASKS.md) documents the implementation, authorization and query-efficiency verification. Older deferred task notes below describe earlier milestones.

Assessments and grades are delivered: immutable publication/new draft versions, group/student assignment, timed online attempts, revisioned answer saving, objective scoring, written review, manual grades, release/hide and CSV exports. See [ASSESSMENTS.md](ASSESSMENTS.md), including scheduler setup and verification. Task mutation workflows remain deferred; earlier deferred exam/grading notes below are historical.

QR attendance is delivered as described in [QR_ATTENDANCE.md](QR_ATTENDANCE.md): private printable cards and replacement, camera/manual identification, explicit verified attendance, four statuses, audit corrections and printable/CSV reports. Grading, exam/task mutation workflows remain independent milestones. Earlier deferred attendance notes below describe previous stages.

Academic organization is delivered as described in [ACADEMIC_ORGANIZATION.md](ACADEMIC_ORGANIZATION.md): definitions, groups, memberships, weekly recurrence, dated sessions and private calendar/list views. Attendance marking, grading and exam/task mutation workflows remain separate milestones.

Student management is now delivered: scoped CRUD/lifecycle, searchable paginated directories, multi-group memberships, preview/confirm CSV imports, permanent student aliases, private profile tabs/photos, encrypted guardian contacts and one-time credentials. See [STUDENT_MANAGEMENT.md](STUDENT_MANAGEMENT.md). Academic grading, exam-taking, task submission and attendance mutation workflows remain separate milestones.

Implementation update, 2026-11-08: authentication and complete teacher/workspace administration are now delivered, including scoped private collections, public profiles, lifecycle, avatars and safe slug aliases. See [AUTHENTICATION.md](AUTHENTICATION.md) and [WORKSPACE_MANAGEMENT.md](WORKSPACE_MANAGEMENT.md). Educational mutation workflows below remain separate work; the historical stage descriptions are not the current feature inventory.

This stage delivers planning files only. No application scaffold, dependency installation, feature code, migrations, credentials or database changes are authorized by this document itself. A subsequent implementation request can execute these milestones in order, preserving this documentation and any intervening work.

Subsequent explicitly authorized frontend milestones have implemented the bootstrap, public marketing and fictional workspace previews; see [FRONTEND_FOUNDATION.md](FRONTEND_FOUNDATION.md), [PUBLIC_MARKETING.md](PUBLIC_MARKETING.md) and [WORKSPACE_PREVIEWS.md](WORKSPACE_PREVIEWS.md). Their mock dialogs do not complete the identity, provisioning, grading, exam or attendance backend milestones below.

The subsequent schema milestone implements migrations, models, relations, factories and fictional seed data only; see [SCHEMA_IMPLEMENTATION.md](SCHEMA_IMPLEMENTATION.md). Fresh MySQL migration/rollback/rebuild and constraint tests now exist. This does not complete the authentication, authorization, provisioning, grading, publication or attendance workflows in the milestones below.

## 0. Environment and reproducible bootstrap

Upgrade development/web PHP to the selected supported runtime (recommend 8.4), provision target MySQL 8.4 and confirm production hosting supports both. Check Composer extensions and build-tool engines. Use `npm.cmd` on this PowerShell environment. Establish Git deliberately; the inspected folder has no repository.

Generate the reviewed stable official Laravel Vue starter kit in a temporary sibling/staging location where permitted, inspect it, then merge deliberately into this workspace while preserving `AGENTS.md` and `docs/`. Do not run a project generator over existing files. Select built-in Laravel authentication, not external identity or team/workspace defaults that conflict with this schema. Review generated scripts before execution because starter setup may run migrations automatically. Configure MySQL explicitly; never leave production on starter SQLite defaults.

Exit: committed dependency lockfiles, documented runtime versions, production asset build, configured PHP/frontend format/type/static checks and a passing starter smoke test on MySQL. Verify selected kit's actual test scripts rather than assuming command names. Run dependency audits and remove unused starter features with tests after understanding their dependencies. Laravel 12 is only a documented short-term fallback if runtime upgrade is impossible, requiring an early upgrade deadline before its security support ends.

## 1. Tenant and identity security foundation

Create tenants, separate admin/provider, tenant accounts, students, composite keys, owner constraint and reserved-slug validation. Implement request-scoped tenant resolution and separate admin target context. Provision initial admin plus independent owner through a secure interactive command; no committed/default password. Adapt Fortify to tenant phone lookup, independent admin lookup, normalized phones, throttling and mandatory initial password change. Disable public signup and default email recovery/backend endpoints.

Establish Policies, safe intended redirects, session version checks, archive/suspension checks, redacted audit events, locale/appearance preferences and tenant-aware serialization. No educational module proceeds until isolation passes.

Exit: MySQL constraint tests and HTTP tests with two tenants, shared phone across tenants, two students in one tenant, owner/admin permutations, disabled identities, missing context, reserved/duplicate/archived slugs, cross-tenant IDs, role mass assignment, guard isolation and old-session revocation. Direct attempts to register/reset publicly must fail.

## 2. Bilingual shell and public pages

Build shared tokens, translated validation/dictionaries, RTL/LTR direction handling, theme bootstrap, public Vue/Inertia pages (per subsequent user direction) and Vue authenticated layouts. Public marketing and login mock UI now exist; see PUBLIC_MARKETING.md. Add protected profile skeletons with allowlisted props. Future backend work must implement contact validation, throttling, private tenant/admin inboxes and retention configuration. Configure published-only public pages and review metadata/indexing.

Exit: full locale/theme/viewport matrix on login, marketing, profile shell and errors; no private props in public responses/caches; contact isolation and spam controls verified. Measure initial assets and review keyboard/focus behavior.

## 3. Student lifecycle and import

Implement manual student creation/update/archive/restore, independent accounts, private profile, recent-auth credential generation/reset and one-time secret presentation. Add bounded UTF-8 CSV preview, duplicate/conflict reporting, immutable target tenant, resumable row processing and cleanup. CSV fields: name, international phone and optional internal reference/slug. Do not accept roles, tenant IDs or passwords.

Exit: no cross-tenant writes, no silent duplicate updates, safe CSV handling, one-time secret never in logs/flash/export/queue, old sessions revoked, mandatory change enforced, replayed imports idempotent, archived histories preserved and expired artifacts removed. Test partial failures with meaningful row status.

## 4. Teaching operations

Implement groups/memberships, weekly rules, bounded dated-session generation, explicit session rosters, cancellation/rescheduling and manual attendance. Add student own-schedule/attendance views. Generate local profile QR assets and teacher/admin scan navigation with manual fallback and explicit session confirmation. Choose a QR package only after maintenance/license and payload-size review.

Exit: cross-tenant roster attempts fail, DST/overlap/date validation is explicit, duplicate generation/attendance is idempotent, group changes preserve history, students cannot mark attendance and GET scans never mutate state. Verify a copied QR alone grants no access; real device scan works in both directions/themes.

## 5. Manual grades and text tasks

Build manual assessments and bounded final results, feedback/release controls and audited revisions on the implemented schema. Add bilingual task workflows, group recipient snapshots, text draft/final submissions and teacher review. Use student-centered read models for released progress.

Exit: students see only own released records, hidden notes and unpublished grades never serialize, score/max constraints hold, due-time edits/submissions are enforced server-side, overlapping groups do not duplicate recipients and archived memberships do not remove historical records.

## 6. Objective exams

Implement draft/version publication, single-choice/boolean questions, private keys, group assignment snapshots, one-attempt start, answer autosave with revisions, deadlines, idempotent finalization and automatic grading. Add scheduled expiry reconciliation and separate result/answer release controls. Published versions remain immutable.

Exit: use actual MySQL/concurrent requests for double start, simultaneous autosave/submit, stale revision, deadline boundary, worker delay and repeated finalization. Reject foreign question/option/version/recipient IDs. Inspect raw Inertia payloads for keys and unreleased scores. Verify offline/reconnect behavior uses server-saved answers; never store answers locally. Load-test an operator-agreed peak and record acceptable response times and capacity.

## 7. Platform operations and launch readiness

Complete explicit admin tenant-management variants and sensitive access auditing as each domain matures; test them throughout, rather than deferring admin security to launch. Finalize platform content, inquiry handling, suspension/restore workflows and operational dashboards. No tenant impersonation or ownership transfer in V1.

Set retention with the operator before real PII, configure encrypted off-host backups, restore rehearsal, scheduler/worker supervision, private storage cleanup, production headers, HTTPS, public web root, least-privilege DB credentials, log redaction and alerting. Create deployment and incident runbooks and define additive migration/recovery steps.

Exit: full permission matrix, MySQL migrations/restore rehearsal, security/dependency audits, measured mobile/bundle checks, bilingual accessibility review and concurrency results. Verify deployment does not require Node serving, Redis, external QR APIs or new paid services. Resolve legal/consent/retention and shared-phone constraints before onboarding real students. Do not promise a launch date or hosting capacity without these results.

## Validation policy

Use focused unit tests for slug/phone normalization and grading rules, HTTP/Policy tests for all protected routes, MySQL integration tests for constraints/transactions and selected end-to-end flows for bilingual login, credential reset, QR attendance and exam submission. Use the framework's supported test tooling; avoid adding packages solely to mirror simple implementation details. Check type safety, formatting and production builds on each relevant milestone.

Every delivery reports changed behavior, verification performed, risks and missing prerequisites. A failed isolation, credential or grading test blocks the affected milestone. Documentation-only changes need file/link/content review, not fabricated application tests.

## Architecture decisions requiring continued attention

| Decision | Current baseline / when to revisit |
| --- | --- |
| Independent tenant accounts | Permanent security contract; no automatic linking by phone |
| Admin and owner separation | Independent credentials; explicit admin routes; test every new management action |
| One owner, no assistants | Enforce now; add memberships/permissions only with a future approved role model |
| Shared family phones | Unsupported within one tenant; resolve product identifier needs before affected imports |
| MCQ/true-false and manual short answers, one attempt | The schema now supports these three types. Implement manual review before finalizing short-answer results; retakes/other question types need deliberate constraint and policy review. |
| Text-only tasks/CSV-only import | Avoid attachments/spreadsheet storage and dependencies; revisit only for demonstrated requirements |
| No persistent SSR process | Public Vue/Inertia and shared design; revisit only if measured indexing/performance needs justify operating SSR |
| Retention and capacity | Operator-specific; establish before production, verify with actual restore/load tests |
