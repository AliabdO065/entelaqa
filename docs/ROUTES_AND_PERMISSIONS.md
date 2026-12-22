# Routes and permissions

2026-12-22 extension: [WORKSPACE_DELEGATES.md](WORKSPACE_DELEGATES.md) defines one canonical primary owner plus one independent, platform-admin-created full-permission workspace delegate. Both use owner module permissions; canonical identity, tenant isolation, actor audit IDs, platform-only configuration and restricted assistant roles remain distinct. This supersedes historical wording that only one owner-role login can exist.

Current implementation (2026-12-04): optional assistant accounts and per-teacher student/educational isolation are documented in [TEACHER_TEAM.md](TEACHER_TEAM.md). This supersedes earlier one-teacher-only/proposal wording; the single owner, separate admin guard and one-database boundaries remain.


Owner GET `/{teacherSlug}/settings` redirects to the unified portfolio editor after authorization. The portfolio POST's optional owner-only workspace_settings payload is allowlisted, tenant-locked and fingerprint/revision checked; students cannot read or modify it. Legacy PATCH/admin routes retain their original gates. Academic navigation is grouped without changing route permissions. See [UNIFIED_PROFILE_AND_ACADEMIC_NAV.md](UNIFIED_PROFILE_AND_ACADEMIC_NAV.md).

Standalone own-portfolio editing and owner-only public team-card/image routes are described in [PORTFOLIO_AND_PROGRESS_UX.md](PORTFOLIO_AND_PROGRESS_UX.md). Team cards confer no authentication/management permissions. Task progress responses now return only the authorized assignment's confirmed status/revision DTO.

Private file sharing now uses tenant `/resources` and explicit admin tenant routes; list/download are authorized, uploads/archive are staff-only POSTs. See [LEARNING_RESOURCES.md](LEARNING_RESOURCES.md). No team permissions are activated by the separate team proposal.

Friendly GET entry aliases and teacher-handle navigation are documented in [ENTRY_ROUTES.md](ENTRY_ROUTES.md). They preserve separate guards, tenant authorization and canonical mutation routes.

Finance extension: `/admin/finance` is the separate platform ledger; `/{teacherSlug}/finance` and `/admin/tenants/{adminTenant}/finance` are tenant reports. FinancePolicy authorizes reads and every validated POST inside locked, fresh-actor transactions. Students have no finance access. Scoped student/charge/entry IDs fail closed; no finance DELETE or public payment endpoints exist. GETs are read-only; authorized screens POST idempotent calculation for previously confirmed arrangements. [FINANCE.md](FINANCE.md) contains the route matrix and separate-admin boundaries.

Bare public usernames: the existing single-segment GET now dispatches to an existing reserved workspace first, otherwise to a published allowlisted portfolio. Canonical `/{handle}` links omit `@`; `/@` and `/p/` compatibility remains. System routes retain precedence and unpublished student portfolios still return 404. No guest access to protected academic profiles is added.

Public presentation extension: `GET /@{handle}` reuses the global portfolio reservation lookup and existing active tenant/account/publication gates. Old `/p` URLs remain supported. Teacher short profiles include their public contact form; student profiles here include explicitly published presentation fields only, never private academic data. No cross-tenant login or new public user directory. See [CLIENT_PRESENTATION_POLISH.md](CLIENT_PRESENTATION_POLISH.md).

Authorized exception for presentation only: `/p/{handle}` and its controlled image route expose explicit opt-in portfolio content after lifecycle/publication checks. `/{teacherSlug}/portfolio/settings` and private draft images require own-account authorization. Private student profile/QR/educational routes remain protected. No global login usernames or public student directory were introduced. See [PERSONAL_PORTFOLIOS.md](PERSONAL_PORTFOLIOS.md).

Private `/community` routes now exist under both a route-resolved teacher workspace and explicit admin tenant context. Staff publish/edit/archive; students respond only for themselves before the deadline; only authorized staff retrieve participant lists. See the route and Policy matrix in [COMMUNITY.md](COMMUNITY.md). No chat or public community endpoints were added.

Directory scaling update: existing staff GET directories accept an allowlisted `search_by` (`all`, `mobile`, `username`, `slug`). Only the platform student directory accepts `workspace_search`/`workspace_page`; these never confer tenant authority. Workspace choices are bounded and the selected authorized context stays pinned. No new public endpoints were added. See [SCALABILITY_IMPROVEMENTS.md](SCALABILITY_IMPROVEMENTS.md).

Directory scaling update (2026-11-17): existing student/teacher GET directories accept allowlisted `search_by` values (`all`, `mobile`, `username`, `slug`). Only `/admin/students` accepts `workspace_search` and independent `workspace_page` parameters; choices are paginated and the selected workspace remains pinned. No new endpoint or authorization bypass is added. [SCALABILITY_IMPROVEMENTS.md](SCALABILITY_IMPROVEMENTS.md) defines matching and lock behavior.

Tenant login now accepts mobile or username through the same existing POST route, selected by `login_method`. Username edits reuse authorized workspace/student management routes and revoke old sessions; public/student self-service cannot assign identities. Admin login remains mobile-only. [PHONE_AND_USERNAME_LOGIN.md](PHONE_AND_USERNAME_LOGIN.md) is the current identifier/throttle/phone-entry contract; no registration route is introduced.

Final audit update (2026-11-09): [STAGE_COMPLETION_MATRIX.md](STAGE_COMPLETION_MATRIX.md) and [FINAL_ARCHITECTURE_SUMMARY.md](FINAL_ARCHITECTURE_SUMMARY.md) are the current implementation inventory. Older milestone/future-tense statements below are historical and do not override the delivered domain contracts. Deployment and remaining environment gates are in [DEPLOYMENT.md](DEPLOYMENT.md) and [OUTSTANDING_ISSUES.md](OUTSTANDING_ISSUES.md).

Public marketing and contact are now connected to the database. [PUBLIC_CONTACT_AND_SETTINGS.md](PUBLIC_CONTACT_AND_SETTINGS.md) is the current contract for public submissions, anti-spam, separate platform/tenant inboxes, encrypted staff notes, editable bilingual site/teacher branding, controlled photos and SEO. It supersedes historical mock-contact/config-only content notes below. Public signup remains disabled.

The student profile root/overview now displays a connected private dashboard, and `/tasks` supports staff directories/creation/publication plus own-student task views/progress. Nested assignment IDs bind inside the trusted tenant/task; only the owning student may change completion. The existing `/{studentSlug}/tasks` path retains a 200 response through the real own-task controller after profile authorization. See [STUDENT_PORTAL_AND_TASKS.md](STUDENT_PORTAL_AND_TASKS.md) for the full route/permission matrix; older deferred task-workflow notes are historical.

Assessment routes now implement staff draft editing/publication, assignment snapshots, manual/online grading and reports, plus own-student starts/saves/submission and released review. The full route matrix and invariants are in [ASSESSMENTS.md](ASSESSMENTS.md). Only assigned students can start within the server window; all attempt IDs bind inside the trusted tenant/assessment. Keys and unreleased grading data never reach students. Earlier one-attempt/deferred endpoint notes are superseded.

Real protected QR navigation/card printing, staff attendance windows, lookup/confirm/correction/history and reports are now implemented. See the complete route and policy matrix in [QR_ATTENDANCE.md](QR_ATTENDANCE.md). All attendance writes are authorized POSTs; GETs never mark attendance, and QR possession never bypasses session authentication or student ownership.

Teacher-scoped academic catalogs, groups/enrollments and recurring/dated lesson management now exist under teacher and explicit admin tenant prefixes. Students receive only enrolled-group/private-calendar views. See [ACADEMIC_ORGANIZATION.md](ACADEMIC_ORGANIZATION.md) for the implemented route and authorization inventory.

Student CRUD, archive/restore, staff bulk operations, CSV import, private profile tabs and credential rotation are now implemented: [STUDENT_MANAGEMENT.md](STUDENT_MANAGEMENT.md) is their authoritative route/security inventory. Student slugs are now editable by authorized staff with permanent reservations and authorized safe-GET redirects, superseding earlier immutable-slug notes below.

The complete route contract below includes planned business workflows. Authentication, password changes and scoped read-only entry routes are now implemented; [AUTHENTICATION.md](AUTHENTICATION.md) is the precise implemented-route inventory and security behavior. Its database-backed login supersedes the historical mock-login description below. Explicit system routes precede dynamic routes. Use named Laravel routes and generated/typed helpers where supplied by the chosen kit. No Vue Router or public API is required.

Teacher/workspace management is now implemented as documented in [WORKSPACE_MANAGEMENT.md](WORKSPACE_MANAGEMENT.md), including creation, editing, lifecycle, protected collections and public database profiles. It supersedes the historical config-only public profile notes and the teacher-slug immutability proposal: admin changes now preserve every issued slug and redirect safe GETs, while old-name mutations are rejected. Student slugs are now staff-editable with permanent reservations as documented in STUDENT_MANAGEMENT.md.

Frontend foundation exception: `/` serves the marketing prototype, and local/testing-only `/demo/dashboard/{section?}`, `/demo/student` and `/demo/components` serve fictional UI fixtures when `FRONTEND_DEMO_ENABLED=true`. These do not implement protected tenant routes or permissions. Production always returns 404 for demos regardless of the flag. Reserve `demo` alongside the registry below; do not replace this gate with publicly accessible real student records.

The workspace preview stage adds `/demo/admin/{section?}`, staff/self student-profile previews, exam builder/taking and visual state routes under the same gate. See [WORKSPACE_PREVIEWS.md](WORKSPACE_PREVIEWS.md) for their allowlisted modes and fixture IDs. All are GET-only, private/no-store, noindex demonstrations. Their fixture filters and demo role labels do not implement the production permissions below; `/admin` and protected tenant record URLs remain absent.

Public marketing stage: `GET /{teacherSlug}` renders only configured active/published public content; `GET /{teacherSlug}/login` renders a mock login form for a configured active workspace, with only its slug, display name and public-page availability flag. The first template is `/physics-studio`. Reserved names are excluded at route matching and checked again by `App\Support\ReservedSlugs`; unknown/inactive workspaces return 404. These pages are intentionally public in production. No contact, login or registration submission API is installed. The `POST` routes below remain planned, not implemented.

## Slug and binding rules

Canonical teacher/student slugs: ASCII lowercase `[a-z0-9]+(?:-[a-z0-9]+)*`, 3-64 characters, no leading/trailing hyphen, no whitespace, dot, slash or percent encoding. Reject noncanonical writes. Student defaults use a random opaque identifier, not a phone or full name. Staff-managed student link changes reserve every name in `student_slugs` and redirect safe GETs only after student-specific authorization. Admin-managed teacher slug changes reserve all previous names permanently in `tenant_slugs`, redirect safe GETs as documented in `WORKSPACE_MANAGEMENT.md` and reject mutations on previous names. Neither namespace reuses archived reservations.

Maintain one backend reserved-slug service/config used by provisioning, imports and validation. Reserve all first-level application/infrastructure segments for tenant slugs and all fixed tenant-level segments for student slugs; use the same conservative union in both namespaces:

`admin, api, app, assets, attendance, auth, build, calendar, change-password, confirm-password, contact, create, dashboard, edit, email, exams, favicon, forgot-password, grades, groups, health, horizon, imports, inertia, lang, locale, login, logout, marketing, notifications, password, preferences, privacy, profile, qr, register, registration, reset-password, resources, robots, sanctum, schedules, sessions, settings, sitemap, storage, students, tasks, teachers, telescope, tenants, terms, two-factor, up, user, users, verify-email, vendor, welcome, well-known`.

Also reserve actual filename/extension paths such as `favicon.ico`, `robots.txt`, `sitemap.xml`, `.well-known`, and installed tool prefixes even if currently excluded by syntax. Any new fixed route must update this registry and collision tests before release. Never assume this initial list can predict every future route. Do not enable a debug tool at a path already issued as a tenant slug.

Tenant middleware resolves only active tenants for private routes; unpublished teacher pages return 404 publicly. Login can exist for an active unpublished tenant. Tenant-scoped binding resolves students through `tenant->students()`, not a global slug lookup. Nested record IDs also bind within tenant and student/recipient relations. Cross-tenant or other-student records return a non-disclosing 404; role-forbidden actions on visible resources return 403. Inactive identities cannot continue authenticated actions.

## Public and authentication routes

| Method and path | Access and behavior |
| --- | --- |
| `GET /` | Public platform marketing |
| `GET /privacy`, `GET /terms` | Public bilingual policies |
| `POST /contact` | Validated/throttled platform inquiry |
| `POST /preferences/locale` | Validated `ar/en`; CSRF, same-origin safe return; guest cookie/account preference |
| `POST /preferences/appearance` | Validated light/dark; same protections |
| `GET /{teacherSlug}` | Published teacher marketing fields only |
| `POST /{teacherSlug}/contact` | Validated/throttled inquiry assigned to resolved tenant |
| `GET, POST /{teacherSlug}/login` | Tenant phone/password flow, generic errors, per-tenant throttling; active tenant required |
| `POST /{teacherSlug}/logout` | Tenant guard only; CSRF and safe session/token handling |
| `GET, PUT /{teacherSlug}/change-password` | Authenticated tenant account; mandatory initial change gate allows these and logout |
| `GET, POST /admin/login` | Separate admin guard/provider, phone/password, throttled |
| `POST /admin/logout` | Admin guard only; CSRF |
| `GET, PUT /admin/change-password` | Authenticated admin; mandatory change gate |

Registration endpoints and public password recovery are absent, including default Fortify/starter-kit routes. Unauthenticated protected GET requests redirect to the appropriate workspace/admin login without disclosing private props. After login, owner goes to workspace dashboard, student to own profile, admin to `/admin`. Validate intended URLs against tenant/guard and authorization. A different active tenant login requires explicit switch, never silent rebinding.

## Tenant application

Every route below has tenant resolution, tenant guard, active-account/tenant checks, initial-password gate, scoped binding and a Policy. Mutations add Form Requests, CSRF, transactions where needed and audit where sensitive. Teacher means the current tenant's owner; platform admin uses the separate admin surface below.

| Method and path | Permission |
| --- | --- |
| `GET /{teacherSlug}/dashboard` | Owner only |
| `GET, PATCH /{teacherSlug}/settings` | Owner; public page/settings allowlist, no tenant/owner/slug mutation |
| `GET, POST /{teacherSlug}/students` | Owner; paginated list / provisioning |
| `PATCH, DELETE /{teacherSlug}/students/{student}` | Owner; update / archive, not purge |
| `POST /{teacherSlug}/students/{student}/restore` | Owner; validate account lifecycle |
| `POST /{teacherSlug}/students/{student}/password-reset` | Owner with recent reauthentication; one-time replacement response |
| `GET, POST /{teacherSlug}/imports` | Owner; list / upload preview |
| `GET /{teacherSlug}/imports/{batch}` | Owner, same tenant |
| `POST /{teacherSlug}/imports/{batch}/confirm` | Owner; revalidate and enqueue/execute bounded import |
| `GET /{teacherSlug}/{studentSlug}` | Matching student or owner |
| `GET /{teacherSlug}/{studentSlug}/qr` | Matching student or owner; protected QR representation, no attendance mutation |
| `GET /{teacherSlug}/{studentSlug}/grades` | Own released grades for student; owner sees authorized full history |
| `GET /{teacherSlug}/{studentSlug}/attendance` | Own attendance for student; owner full history |
| `GET /{teacherSlug}/{studentSlug}/tasks` | Own assigned tasks for student; owner review |
| `GET /{teacherSlug}/{studentSlug}/exams` | Own assigned exams for student; owner review |
| `GET, POST /{teacherSlug}/groups` | Owner list/create |
| `GET, PATCH, DELETE /{teacherSlug}/groups/{group}` | Owner detail/update/archive |
| `PUT /{teacherSlug}/groups/{group}/memberships` | Owner; validate each submitted student and audit roster changes |
| `GET, POST /{teacherSlug}/schedules` | Owner list/create rules |
| `PATCH, DELETE /{teacherSlug}/schedules/{rule}` | Owner update/archive rule |
| `GET, POST /{teacherSlug}/sessions` | Owner list/create dated sessions |
| `POST /{teacherSlug}/schedules/{rule}/generate` | Owner, bounded date range, idempotent generation |
| `GET, PATCH /{teacherSlug}/sessions/{session}` | Owner detail/reschedule/cancel via validated transition |
| `PUT /{teacherSlug}/sessions/{session}/roster` | Owner, explicit audited roster adjustment |
| `PUT /{teacherSlug}/sessions/{session}/attendance/{student}` | Owner, student must be in session roster; manual or QR confirmation |
| `GET, POST /{teacherSlug}/grades` | Owner list/create grade items |
| `PATCH /{teacherSlug}/grades/{item}` | Owner validated item/release changes |
| `PUT /{teacherSlug}/grades/{item}/students/{student}` | Owner manual grade entry/correction |
| `GET, POST /{teacherSlug}/tasks` | Owner list/create |
| `GET, PATCH, DELETE /{teacherSlug}/tasks/{task}` | Owner detail/update/archive |
| `POST /{teacherSlug}/tasks/{task}/publish` | Owner validates targets, snapshots recipients |
| `PATCH /{teacherSlug}/tasks/{task}/recipients/{recipient}/review` | Owner feedback/completion review |
| `GET, POST /{teacherSlug}/exams` | Owner list/create exam container/draft version |
| `GET, PATCH /{teacherSlug}/exams/{exam}/versions/{version}` | Owner detail/edit unpublished version only |
| `POST /{teacherSlug}/exams/{exam}/versions/{version}/publish` | Owner validates full immutable question set |
| `POST /{teacherSlug}/exams/{exam}/assignments` | Owner published version + recipient snapshot |
| `PATCH /{teacherSlug}/exams/{exam}/assignments/{assignment}` | Owner validated lifecycle/result/answer release; never rewrites attempted exam version |
| `GET /{teacherSlug}/contact` | Owner sees own tenant inquiries |
| `PATCH /{teacherSlug}/contact/{inquiry}` | Owner updates matching inquiry status |

Students do not use owner resource-list routes. Student detail/submission routes below bind via their own student and recipient, not arbitrary exam/task IDs:

| Method and path | Permission |
| --- | --- |
| `GET /{teacherSlug}/{studentSlug}/tasks/{recipient}` | Matching student and assigned published task, or owner |
| `PUT /{teacherSlug}/{studentSlug}/tasks/{recipient}/submission` | Matching student; draft autosave only before deadline |
| `POST /{teacherSlug}/{studentSlug}/tasks/{recipient}/submit` | Matching student; finalize once before deadline |
| `GET /{teacherSlug}/{studentSlug}/exams/{recipient}` | Matching student assignment view, or owner; serialize by role/release |
| `POST /{teacherSlug}/{studentSlug}/exams/{recipient}/attempt` | Matching student; start once in availability window |
| `PUT /{teacherSlug}/{studentSlug}/exams/{recipient}/attempt/answers/{question}` | Matching student, active own attempt, matching version and deadline |
| `POST /{teacherSlug}/{studentSlug}/exams/{recipient}/attempt/submit` | Matching student; idempotent server finalization |

Owner read permission never means permission to submit an exam as the student. Student schedule/group information is included in own profile only, with no peer roster. Personal password/locale/appearance changes use explicit preference routes; students cannot edit phone, slug, role or private teacher notes.

## Platform administration

| Method and path | Admin-only behavior |
| --- | --- |
| `GET /admin` | Platform overview |
| `GET, POST /admin/tenants` | List / atomic tenant+owner provisioning |
| `GET, PATCH, DELETE /admin/tenants/{tenant}` | Inspect / settings or suspension / archive |
| `POST /admin/tenants/{tenant}/restore` | Validated restore |
| `POST /admin/tenants/{tenant}/owner/password-reset` | Separate owner reset with reauthentication/audit |
| `GET, PATCH /admin/marketing/{page}` | Platform public content |
| `GET /admin/contact` | Platform and tenant inquiries with explicit filtering |
| `PATCH /admin/contact/{inquiry}` | Inquiry status |
| `GET /admin/audit` | Filtered, paginated audit events; no mutation |
| `/admin/tenants/{tenant}/...` | Explicit tenant-management variants of owner/student-management reads and staff mutations above, using admin guard and target TenantContext; no student exam/task submission variants |

Implement those variants as named, explicit resource routes when each feature is built; no arbitrary wildcard forwarding controller. Admin can inspect any protected student profile under this admin namespace with audit context. Scanning a student QR while signed in only as admin offers the authorized admin profile route rather than borrowing tenant authentication. Suspending a tenant blocks owner/student access; admin can inspect and restore but must explicitly restore before normal educational mutations.

## Permission invariants and negative tests

The private community board also supports student-only vote/final-challenge submission and own-answer retrieval, plus staff-only paginated answer review. Every child binding includes the route tenant and post. Published interactive content is immutable, student results are gated and peer answers/votes remain private. Exact method/path contracts are in [POLLS_AND_WEEKLY_CHALLENGES.md](POLLS_AND_WEEKLY_CHALLENGES.md).

| Resource/action | Admin | Current owner | Student |
| --- | --- | --- | --- |
| Tenant provisioning/status | All tenants | None | None |
| Students/credentials/imports | Explicit target tenant | Own tenant | Own password change only |
| Profile/history | All through admin | Own tenant | Own allowlisted history |
| Group/session/task/exam management | Explicit target tenant | Own tenant | None |
| Attendance confirmation/correction | Explicit target tenant | Own tenant | None |
| Exam/task student submission | None | None | Own assigned eligible attempt/submission |
| Private keys/teacher notes | Authorized staff | Own tenant | None; released explanations only |
| Audit/inquiries | All | Own inquiries; no platform audit | None |

Required tests cover role and tenant permutations for list/detail/mutation routes, another student's slug and child IDs, malformed slugs, reserved names, missing tenant context, archived records, intended-URL attacks, GET attendance attempts, rejected mass assignment, disabled registration, mandatory password change and guard isolation. Test direct HTTP requests, not just menu visibility.

## Reports, own salary and meetings (2026-12-15)

See [ACADEMY_REPORTS_SALARIES_MEETINGS.md](ACADEMY_REPORTS_SALARIES_MEETINGS.md) for the additive schema, private reports/guardian boundaries, optional encrypted lesson links and owner-managed salary calculation/confirmed cash recording. An assistant can view only their own salary through the dedicated payroll path; general finance/team access remains denied. This supersedes historical exclusions only for these explicitly implemented modules.
