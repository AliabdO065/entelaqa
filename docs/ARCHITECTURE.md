# Architecture

2026-12-22 extension: [WORKSPACE_DELEGATES.md](WORKSPACE_DELEGATES.md) defines one canonical primary owner plus one independent, platform-admin-created full-permission workspace delegate. Both use owner module permissions; canonical identity, tenant isolation, actor audit IDs, platform-only configuration and restricted assistant roles remain distinct. This supersedes historical wording that only one owner-role login can exist.

Current implementation (2026-12-04): optional assistant accounts and per-teacher student/educational isolation are documented in [TEACHER_TEAM.md](TEACHER_TEAM.md). This supersedes earlier one-teacher-only/proposal wording; the single owner, separate admin guard and one-database boundaries remain.


Unified public editing: [UNIFIED_PROFILE_AND_ACADEMIC_NAV.md](UNIFIED_PROFILE_AND_ACADEMIC_NAV.md) is the current owner editor contract. Optional owner workspace settings and portfolio content save atomically with Policies, tenant locks, a public-field fingerprint and portfolio revision; publication is explicit and draft biography never leaks through fallback pages. Legacy admin/PATCH compatibility remains. Teacher academic navigation is grouped without changing tenant data access.

Simple finance tracking is an authorized extension (2026-12-03), documented in [FINANCE.md](FINANCE.md). Five normalized tables preserve one-database tenancy and separate platform accounting. Focused Policies, Form Requests, exact-decimal actions, bounded reports and idempotent accrual implement per-student arrangements, actual receipts/allocations and categorized expenses. No gateway, API layer, queue or chart dependency is introduced.

Personal portfolios add an explicitly public, opt-in allowlisted presentation surface at `/p/{handle}` backed by tenant-owned records and global permanent handle reservations. These handles never merge tenant accounts or expose educational profiles. Own-account Policies, active lifecycle/publication gates and controlled private-disk image serving remain authoritative. See [PERSONAL_PORTFOLIOS.md](PERSONAL_PORTFOLIOS.md).

Quick polls and weekly challenges extend the same private community module with type-constrained composite FKs, own-student participation locks, server deadlines and private ephemeral answer retrieval. No infrastructure/dependency change. See [POLLS_AND_WEEKLY_CHALLENGES.md](POLLS_AND_WEEKLY_CHALLENGES.md).

Private workspace community boards and structured activity RSVPs are implemented in [COMMUNITY.md](COMMUNITY.md), using existing session guards, Policies and one MySQL database. No chat service or public peer profiles were introduced.

2026-11-17 scaling update: paginated platform workspace choices, allowlisted identifier search and shared lifecycle gates with exclusive per-student exam writes are documented in [SCALABILITY_IMPROVEMENTS.md](SCALABILITY_IMPROVEMENTS.md). One-database tenancy and all authorization/publication boundaries are preserved.

Tenant authentication now supports either canonical mobile or lowercase per-tenant username, with shared known-account throttles and staff-only identifier management. Platform authentication remains separate/mobile-only. See [PHONE_AND_USERNAME_LOGIN.md](PHONE_AND_USERNAME_LOGIN.md) for the implemented extension, superseding historical phone-only tenant-login wording. Country selection remains a lightweight local Vue helper; server phone validation stays authoritative.

Final audit update (2026-11-09): [STAGE_COMPLETION_MATRIX.md](STAGE_COMPLETION_MATRIX.md) and [FINAL_ARCHITECTURE_SUMMARY.md](FINAL_ARCHITECTURE_SUMMARY.md) are the current implementation inventory. Older milestone/future-tense statements below are historical and do not override the delivered domain contracts. Deployment and remaining environment gates are in [DEPLOYMENT.md](DEPLOYMENT.md) and [OUTSTANDING_ISSUES.md](OUTSTANDING_ISSUES.md).

Public marketing and contact are now connected to the database. [PUBLIC_CONTACT_AND_SETTINGS.md](PUBLIC_CONTACT_AND_SETTINGS.md) is the current contract for public submissions, anti-spam, separate platform/tenant inboxes, encrypted staff notes, editable bilingual site/teacher branding, controlled photos and SEO. It supersedes historical mock-contact/config-only content notes below. Public signup remains disabled.

The connected student portal now combines bounded own-record queries, explicit grade release/weighted-average rules and enrolled future lessons. Task publication creates durable group/student snapshots; own-student progress uses optimistic revisions, tenant-locked transactions and append-only history. See [STUDENT_PORTAL_AND_TASKS.md](STUDENT_PORTAL_AND_TASKS.md). Existing submissions stay separate and no chart library was added.

Online exams and manual grades now use tenant-locked domain actions, immutable published versions, recipient snapshots, revisioned saves, exact integer-hundredth scoring and a single best fully graded final result. [ASSESSMENTS.md](ASSESSMENTS.md) documents authority boundaries, deadline finalization, result release and Laravel Scheduler operations. No package was added.

Real QR attendance now uses protected opaque card navigation, policy-scoped lookup, actor/window-bound expiring review tickets, explicit confirmation, tenant-locked idempotent writes and correction history. See [QR_ATTENDANCE.md](QR_ATTENDANCE.md). A QR identifies a student and grants no authentication or proof of physical presence.

Academic organization now uses tenant-locked actions, shared capacity-aware enrollment, immutable weekly rule snapshots and UTC dated lesson occurrences. See [ACADEMIC_ORGANIZATION.md](ACADEMIC_ORGANIZATION.md). PHP timezone transitions resolve local times; no external recurrence/calendar package or MySQL timezone tables are required.

Current teacher-management implementation: [WORKSPACE_MANAGEMENT.md](WORKSPACE_MANAGEMENT.md) adds transactional tenant/owner administration, profile/branding updates, explicit admin management views, private avatars and permanent slug reservations. No new dependency or insecure impersonation is introduced. Public teacher presentation is now database-backed; historical config-only and immutable-teacher-slug descriptions below are superseded.

## Authentication implementation update

[AUTHENTICATION.md](AUTHENTICATION.md) supersedes earlier authentication-future/mock-login notes: Laravel session guards, route TenantContext, scoped nested bindings, Policies, status/version checks, first-password change, throttled mobile login and secure initial-admin seeding are implemented without Fortify or new packages. Phone input now defaults local Egyptian mobile numbers to +20 per the approved authentication task; other countries require an explicit prefix. Private read-only entry pages use allowlisted database responses. Domain management/submission workflows and contact submission remain future work. File sessions/cache suit the current single-host deployment; no database session migration is needed.

## Frontend foundation implementation update

The subsequent frontend task adapts official Laravel Vue starter source at commit `896f0d06df764d4318fb8b783c5cf737f2b12633`, with stable Laravel 13 / Inertia 3 packages locked locally. The old tagged starter release uses Laravel 12/Inertia 2, so the pinned current source is used instead. Only its minimal runtime structure and shadcn-vue Button pattern are retained; no stock registration, auth screens, models, migrations or database are installed. `README.md` records run/check commands and `docs/FRONTEND_FOUNDATION.md` records implementation details.

The user subsequently explicitly chose Vue/Inertia for public marketing and login presentation. `/`, `/{teacherSlug}` and `/{teacherSlug}/login` now render those interfaces, superseding the earlier Blade marketing proposal. See `PUBLIC_MARKETING.md` for configurable public content and mock form boundaries. Review metadata/indexing and public JavaScript budgets before launch; no SSR daemon is enabled. Teacher/student demos remain under `/demo/*` with their local/testing flag gate. Protected product routes, authentication and contact submission APIs remain unimplemented. `demo` is reserved.

## Inspected baseline and dependency recommendation

The workspace frontend milestone adds fictional super-admin, teacher and student previews, shared profile/dialog components, local exam drafts and attendance simulations under the existing demo gate. See [WORKSPACE_PREVIEWS.md](WORKSPACE_PREVIEWS.md). It does not implement tenant authentication, private database responses or mutation policies.

On 2026-11-07, the working directory was empty, including hidden entries. No Git repository, `AGENTS.md`, Laravel code, manifests, lockfiles, installed project packages or tests existed. No existing work was overwritten.

| Local tool | Observed | Implication |
| --- | --- | --- |
| PHP | 8.2.12 CLI, XAMPP | Below Laravel 13 minimum; upgrade CLI and web PHP together before scaffolding |
| Composer | 2.8.11 | Available; validate with the chosen PHP runtime |
| Node | 24.16.0 | Available; check chosen build-tool engines during bootstrap |
| npm | 11.13.0 through `npm.cmd` | PowerShell blocks `npm.ps1`; use `npm.cmd`, no execution-policy change required |
| Database client | XAMPP MariaDB 10.4.32 | Client version only; no server connection/version verified. Provision actual MySQL for target parity |
| PHP extensions | Includes PDO MySQL, mbstring, intl, OpenSSL, fileinfo, curl, XML and zip | Still run Composer platform checks against final runtime |

Recommended target: Laravel 13 stable with PHP 8.4, MySQL 8.4 LTS, Vue 3, TypeScript, Inertia 3, Tailwind 4 and shadcn-vue from a reviewed, tagged official Vue starter-kit release. Laravel 13 requires PHP 8.3 minimum; Laravel 12 supports the current PHP but its bug-fix window has ended, making it a poor new-project default on this date. See the [official release/support matrix](https://laravel.com/framework/docs/13.x/releases).

The [official starter-kit documentation](https://laravel.com/framework/docs/13.x/starter-kits) specifies Vue Composition API, TypeScript, Inertia 3 and shadcn-vue. Use its compatible dependency set, then commit exact resolutions in lockfiles. Do not combine old Inertia 2 tutorials with the current kit. Inspect actual tagged manifests rather than copying mutable `main`: the [upstream Composer manifest](https://github.com/laravel/vue-starter-kit/blob/main/composer.json) and [npm manifest](https://github.com/laravel/vue-starter-kit/blob/main/package.json) currently include optional/early-version tooling beyond the core stack. Review that tooling and avoid enabling passkeys, AI integrations or unrelated features for V1.

| Dependency area | Recommendation |
| --- | --- |
| Authentication | Laravel sessions/hashing/Policies and Fortify supplied by the kit; customize tenant phone lookup and remove registration/email-reset assumptions |
| UI/build | Keep kit-compatible Vue/Inertia/Tailwind, TypeScript, Vite integration, Reka primitives and only needed shadcn-vue source components; do not install a second component system |
| Localization | Laravel language files plus a small typed Vue dictionary/composable for two locales; no additional i18n package initially; use native `Intl` |
| Roles/tenancy | PHP backed role enums, Policies and explicit TenantContext; no tenancy or permissions package for three fixed roles |
| Imports | Native streaming CSV parsing; no spreadsheet package; impose byte/row limits |
| QR | One maintained, local-only QR encoder, chosen and licensed at the QR milestone; SVG generation preferred, no external QR service or GD requirement. Camera scanner optional with pasted URL fallback |
| Testing | Keep the selected kit's supported PHPUnit or Pest setup, not both; PHP formatting/static analysis and Vue type/build checks from actual scripts |
| Infrastructure | Database session/queue/cache drivers, scheduler, local private disk, system cron and a supervised queue worker when background imports are enabled |

No packages are installed in this stage. Patch versions, package engines, PHP extensions, licenses and vulnerabilities must be checked during bootstrap using the selected stable release and `composer check-platform-reqs`, `composer audit`, `npm.cmd ci` and `npm.cmd audit`. Do not force peer-dependency resolution or copy prerelease versions to satisfy a nominal stack.

MySQL 8.4 is an established LTS series, selected for broad hosting availability rather than a claim that it is the newest release. Use maintained patches and confirm the provider's support window; see the [MySQL release model](https://dev.mysql.com/doc/refman/8.4/en/mysql-releases.html).

## Application shape

A modular monolith: Identity, Tenancy, Students, Teaching (groups/sessions), Assessment (grades/exams/tasks), PublicSite and Administration. These are code organization boundaries, not services or separate databases. Use standard Laravel models, controllers, Form Requests, Policies and small domain actions such as `ProvisionTenant`, `ResetStudentPassword`, `SubmitExamAttempt` and `ConfirmAttendance`.

Laravel owns routes and future server validation. Public and private presentation uses Vue/Inertia without Vue Router, a public REST API, Sanctum tokens or a global store. Public pages share the existing CSS tokens and locale dictionary, with built assets served by Laravel. Current public forms validate and simulate results only in browser memory; that validation does not replace future server-side validation, authorization or CSRF protection.

## Tenant isolation and identities

Schema milestone update: [SCHEMA_IMPLEMENTATION.md](SCHEMA_IMPLEMENTATION.md) documents the implemented `users`/`student_profiles` names, unified assessments/results, manually graded short answers and separate global lead/activity tables. These supersede the corresponding older names/objective-only/separate-grade proposal below. This milestone adds persistence structures and provider definitions only; tenant authentication, context middleware, Policies, mutations and production DTOs are still future work. Public/demo UI remains unchanged and fixture-backed.

- `tenants` is the workspace boundary, even for the initial teacher. Tenant accounts have non-null `tenant_id`. Platform admins live separately in `platform_admins`.
- Separate `admin` and tenant `web` guards/providers use the same Laravel application but independent authentication state. Never use an admin session as a tenant account. Admin entry to tenant management is through `/admin/tenants/{tenant}/...`, with explicit target context and an audit actor, not silent impersonation.
- Resolve active tenant by canonical slug before tenant login, account lookup, route-model binding or protected queries. Set request-scoped TenantContext; never trust posted tenant IDs. Resolve admin target tenant separately after admin authentication.
- For the lightweight V1, one active tenant login per browser session: switching workspaces requires explicit tenant logout/login. A mismatch yields a safe switch prompt, never automatic credential reuse. Admin login may coexist under its guard. Use distinct guard-aware middleware and session keys; test logout and reset so neither guard inherits the other identity.
- Query through tenant relationships or explicit tenant predicates. Scope nested route bindings and `exists`/`unique` validation. Laravel global scopes may add defense but cannot be the only control. Policies check actor, current context, resource tenant, role, ownership and lifecycle state.
- A student policy requires the actor's student profile to match the requested profile and all child records. Collection queries must filter too: a policy on one record does not authorize a list.
- Privileged cross-tenant reads are dedicated admin actions. No blanket `Gate::before` that bypasses tenant checks or immutable assessment invariants.
- Composite foreign keys prevent cross-tenant relationships; application validation still verifies roles, publication, enrollment and ownership. MySQL does not supply application-level row authorization.

Request sequence: resolve tenant -> authenticate correct guard -> reject inactive identity/tenant -> scope binding -> authorize Policy -> validate Form Request -> execute transactional domain action -> serialize allowlisted result -> audit sensitive changes. Public actions skip authentication but still validate and throttle.

## Authentication and credentials

Normalize phone input server-side to one canonical E.164 representation; map Arabic/Persian digits, require an explicit country code and reject ambiguous local numbers. V1 performs syntax validation, not proof of phone ownership. Tenant login queries `(tenant_id, phone_normalized)`; admin login queries its separate provider. Errors do not disclose account existence. Apply combined tenant+phone and IP throttles; avoid a global phone limiter that unnecessarily couples tenants.

Use secure, HttpOnly, SameSite session cookies and HTTPS; regenerate sessions after login and revoke/reset remember tokens after credential reset. Add account `auth_version` checked on each request to revoke outstanding sessions, including database sessions lacking explicit account mappings. Require a current password/recent reauthentication for sensitive operator credential actions. Prevent setting `role`, `tenant_id` or credential state through generic profile updates.

Temporary passwords use a cryptographic generator, are hashed before persistence and appear once only to the authorized creator in a non-cacheable response. Do not put them in flash/session payloads, logs, audit diffs, CSV downloads, email or queue payloads. If the operator loses the response, issue a new reset. Only password-change/logout routes are usable until first-login change succeeds. No public email/phone recovery in V1. Record reset initiator/time, not secret values.

Deliver a generated password through a dedicated CSRF-protected JSON response into an ephemeral component variable, never through Inertia page props or browser history state. Clear it on dismissal/navigation; do not use a redirect/flash response. Disable response-body capture for this endpoint in observability tools. Imported accounts start with an inaccessible random password hash and mandatory change flag; operators explicitly generate a temporary password afterward, so imports never persist a plaintext credential inventory.

## Educational consistency

- Session and assignment rosters are explicit snapshots; future group membership changes do not rewrite history. Weekly schedule rules generate bounded date ranges, not infinite sessions. Store actual timestamps in UTC with an IANA tenant timezone for interpretation and DST handling.
- Published assessments are immutable snapshots. Each replacement is a new assessment row linked by `supersedes_assessment_id`; recipients and attempts retain the original snapshot. MCQ/boolean answers use private keys and decimal points on the server. Short answers require authorized manual marking before a final result is produced.
- Start attempts atomically with unique constraints and row locks. Compute deadline as the earlier of start+duration and assignment close. Save answers only before deadline with optimistic revision checks; reject stale saves.
- Finalize once in a transaction, using locked persisted answers. Repeated submission returns the existing result. Scheduler finalizes expired attempts; reads can reconcile overdue state so worker delays cannot reopen an exam. Do not grade from queued/browser-calculated totals.
- Manual and online final marks belong to `assessment_results`, unique per concrete assessment/student. An online result references its student's attempt; a manual result has no attempt. Attempts carry timing/status, and answers carry awarded points; do not duplicate the final aggregate in attempts. Explicit assessment/result release timestamps govern student visibility independently of submission state.
- Attendance is an upsert against a session roster with a unique roster key. Validate session, actor, student and status; QR scan only preselects a profile. Confirm presence with a teacher interaction and audit any correction.

## Security, storage and operations

Use escaped plain text for public bios, questions, feedback and submissions; no arbitrary HTML. Apply CSP and other deployment headers, CSRF, field allowlists and upload/import limits. Private Inertia props and exports use `private, no-store`; public caches vary by locale and tenant and never contain authenticated responses. Safe return URLs are validated relative paths within the current workspace; no arbitrary external redirects.

Names, phones and assessments are sensitive. No public student directory, third-party QR endpoint or student analytics by default. Audit provisioning, publication, grade/attendance edits, credential resets, archiving and admin access to sensitive exports. Audit structured, redacted changes, not unrestricted model snapshots. Protect audit records from normal updates/deletes.

Use bounded CSV import staging in private storage, preview without writes, then revalidate and transact each row with resumable statuses. Assign tenant context server-side, ignore/reject role and tenant columns, never accept bulk plaintext passwords. Generate credentials separately after import. CSV export neutralizes spreadsheet-formula prefixes. Queued jobs carry tenant ID, initiating actor ID and nonsecret identifiers; reauthorize current actor/tenant state and clear context after execution. Cache keys and private file paths include tenant IDs; authorized downloads stream through controllers.

Production needs a web server rooted at `public/`, PHP with required extensions/OPcache, MySQL, writable `storage`/cache, cron every minute, and a queue worker only when asynchronous features are used. Build assets in CI/development; Node is not required for serving pages. Disable debug, restrict DB privileges, back up DB/private assets securely, test restore, and document deployment/migration rollback strategy. Set retention for contacts, import artifacts, logs, sessions and educational records; archive is not indefinite permission to retain PII.

## Principal risks

| Risk | Mitigation / release gate |
| --- | --- |
| Tenant leakage via bindings, props, validation, jobs or exports | Two-tenant adversarial tests, composite constraints, Policy coverage and scoped serialization before domain features |
| Existing PHP/database mismatch | Upgrade PHP and provision target MySQL; verify both CLI and web runtimes and MySQL tests before bootstrap acceptance |
| Stock kit exposes registration/email login/settings | Explicit route/provider audit and negative registration/recovery tests; no external identity provider |
| Shared phones cannot distinguish siblings | Document constraint at onboarding; agree a future alternate identifier if needed, never weaken tenant uniqueness |
| Same person has admin and owner credentials | Separate guards and clear current-identity UI; no implicit impersonation |
| QR copied or replayed | Treat URL as navigation; verify physical identity and session roster before attendance confirmation |
| Exam races, deadlines and answer leakage | Immutable versions, locks, idempotency, server clock and explicit public DTOs; concurrency tests |
| Historical/PII retention conflicts | Archive by default; operator-approved retention/anonymization and tested backups before real learners |
| Small hosting cannot support imports/exam peaks | CSV caps, pagination, bounded jobs and measured concurrent exam load; do not promise capacity without testing |
| RTL/theming regressions and oversized UI | Shared tokens, direction providers, visual/accessibility matrix and measured bundle budget |

## cPanel MariaDB trial (2026-12-13)

MySQL remains the tested architecture baseline. An explicitly enabled MariaDB 11.4+ hosting trial now adapts the known CHECK-drop and case-sensitive regex syntax, while preserving tenant keys, role/shape checks and authorization. This is an experimental deployment option requested by the owner, not a verified alternative production baseline. No new database-per-tenant topology, package, or data migration is introduced by creating a release archive. See the cPanel upload guide for isolation, empty database setup, noindex, HTTPS and post-upload validation.
