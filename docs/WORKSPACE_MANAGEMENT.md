# Teacher and workspace management

Owner public editing is now unified in the standalone portfolio page. Owner settings GET/history redirects there, and optional owner workspace settings save atomically with the portfolio under fingerprint/revision checks. Legacy authorized PATCH and admin provisioning remain compatible. See [UNIFIED_PROFILE_AND_ACADEMIC_NAV.md](UNIFIED_PROFILE_AND_ACADEMIC_NAV.md).

The admin overview now uses a distinct platform title, a direct teacher-directory quick link, and student/group counts in each directory row. All create/edit forms use centered popups. Operator navigation and lifecycle behavior are documented in [MANAGEMENT_DIALOGS.md](MANAGEMENT_DIALOGS.md).

Tenant owners now also have staff-managed usernames. Admin creation/edit forms accept the optional identifier, credential responses display it, and renames revoke old sessions. Owner branding settings show the username read-only. Country selectors are shared across phone fields. [PHONE_AND_USERNAME_LOGIN.md](PHONE_AND_USERNAME_LOGIN.md) supersedes the earlier phone-only identifier descriptions; provider separation and Policies remain unchanged.

Final audit update (2026-11-09): [STAGE_COMPLETION_MATRIX.md](STAGE_COMPLETION_MATRIX.md) and [FINAL_ARCHITECTURE_SUMMARY.md](FINAL_ARCHITECTURE_SUMMARY.md) are the current implementation inventory. Older milestone/future-tense statements below are historical and do not override the delivered domain contracts. Deployment and remaining environment gates are in [DEPLOYMENT.md](DEPLOYMENT.md) and [OUTSTANDING_ISSUES.md](OUTSTANDING_ISSUES.md).

Public marketing and contact are now connected to the database. [PUBLIC_CONTACT_AND_SETTINGS.md](PUBLIC_CONTACT_AND_SETTINGS.md) is the current contract for public submissions, anti-spam, separate platform/tenant inboxes, encrypted staff notes, editable bilingual site/teacher branding, controlled photos and SEO. It supersedes historical mock-contact/config-only content notes below. Public signup remains disabled.

Student account CRUD, imports, private profile tabs and credential resets are now implemented separately in [STUDENT_MANAGEMENT.md](STUDENT_MANAGEMENT.md). Its editable student slugs with permanent aliases supersede the earlier immutable-student-slug statement in this document.

Implemented 2026-11-08. The administrator and tenant-owner account tables/guards remain independent. No package was added. Real pages reuse the approved dashboard layout, sidebar, header, mobile drawer, teacher dialog, stat cards, form fields, confirmation dialog and design tokens. Fictional `/demo/*` screens retain their explicit environment gate and mock interactions.

## Schema and upgrade

`2026_11_08_000005_add_workspace_management` adds:

| Table | Change |
| --- | --- |
| `users` | Nullable `email VARCHAR(254)` for private teacher contact; no email authentication or cross-tenant identity linking |
| `tenants` | Nullable Arabic/English headline, introduction and experience; existing biographies remain profile details; JSON `specializations` and `public_grade_levels`; nullable private `avatar_path` |
| `tenant_slugs` | Non-null tenant foreign key with restricted deletion; globally unique ASCII/binary `slug`; timestamps; tenant index. Backfills every existing canonical slug, including archived workspaces. |

The canonical `tenants.slug` and its existing unique constraint remain. New tenant creation reserves its slug in `tenant_slugs`; production creation is enclosed in a database transaction. All issued slugs remain reserved after renames and archive. Teacher `users.mobile` remains unique per tenant, while platform admins retain their own provider/table. No foreign keys or educational records are removed.

Run normal `php artisan migrate`; never refresh an existing database. The migration has been applied to this workstation's real database and preserved existing account credentials. It also passed isolated fresh migration, rollback and rebuild. The verification runner now derives the rollback migration count rather than assuming four files.

## Routes and authorization

| Route | Behavior |
| --- | --- |
| `GET /admin`, `/admin/teachers`, `/admin/tenants` | Real KPIs and teacher directory; validated name/slug/phone search, workspace-status filter and server pagination |
| `POST /admin/tenants` | Active admin Policy + Form Request; atomically creates tenant, owner, slug reservation and secret-free tenant audit event |
| `GET /admin/tenants/{adminTenant}` | Explicit admin overview of a target tenant, including archived tenants; no tenant guard login or impersonation |
| `PATCH /admin/tenants/{adminTenant}` | Admin-only owner identity/status and workspace/profile editing; archived tenants must first be restored |
| `POST /admin/tenants/{adminTenant}/lifecycle` | Validated suspend/reactivate/archive/restore action |
| `DELETE /admin/tenants/{adminTenant}`, `POST /admin/tenants/{adminTenant}/restore` | Explicit archive/restore aliases with fixed server-side action |
| `GET /admin/tenants/{adminTenant}/manage/{section}` | Scoped students, groups, sessions, assessments, grades or tasks; admin identity remains visible |
| `GET /{teacherSlug}/dashboard` | Real owner-only overview and counts |
| `GET /{teacherSlug}/students`, `/groups`, `/sessions`, `/exams`, `/grades`, `/tasks` | Tenant-scoped, paginated owner collections; grades use an explicit tenant query |
| `GET, PATCH /{teacherSlug}/settings` | Owner-only public profile, branding, specializations, levels, publication and avatar editing; phone, slug, roles, owner identity and lifecycle state are prohibited |
| `GET /{teacherSlug}` | Published active database profile, with a public field allowlist; no credentials, private contact email, educational records, questions or answer keys |
| `GET /assets/teachers/{teacherSlug}/avatar` | Validated stored avatar only for an active, published tenant |
| `GET /admin/tenants/{adminTenant}/avatar`, `GET /{teacherSlug}/settings/avatar` | Policy-protected previews for authorized staff/owner |

All mutations retain web session authentication and CSRF protection. Form Requests authorize and validate critical changes; actions reauthorize after locking the tenant. There is no client-selected tenant context, blanket admin bypass or public provisioning endpoint. Tenant-owner resource queries use the route's trusted context. Administrator target IDs bind under the explicit admin namespace.

`ManageWorkspace` creates/updates tenant and owner records in a transaction. Names are bilingual, phones use the existing Egypt-default/international normalizer, optional email is private, profile text is plain escaped text, and specializations/levels are bounded bilingual arrays. Role, tenant/user IDs, credential state, deletion timestamps and avatar paths cannot be submitted through forms.

Suspension and archival block login/private access and hide public pages. All tenant accounts' `auth_version` values are incremented and remember tokens cleared on lifecycle changes, preventing old sessions from reviving after reactivation/restore. An owner phone/account-status change revokes that owner's sessions. Workspaces archive through soft deletion; users, grades, attendance and other historical records remain intact. Reactivating a workspace preserves independently suspended account states.

## Credentials

New owner passwords use cryptographic randomness, are hashed before storage, and require change at first login. The creation endpoint returns the temporary secret once in a private/no-store JSON response. It never places it in an Inertia page, flash/session value, audit event or subsequent directory/detail response.

The live teacher dialog uses native same-origin `fetch` and the XSRF cookie. The temporary credential view exists only in a component ref, with explicit copy, and clears on dismissal, navigation and unmount. Directory refresh happens after dismissal. Form drafts use unremembered component state. No local/session storage or remember key is used. Losing the creation response does not make the previous password retrievable. Existing teacher editing never generates or resets a password implicitly.

Inertia DevTools recording is explicitly disabled, including in local development: its upstream default records page props in local environments. This prevents private staff/student DTOs from being persisted in diagnostic request files. Do not enable response-body capture on credential endpoints in other observability tooling.

## Public profiles, avatars and slugs

`PublicTeacherCatalog` now reads active published tenants, so new teachers and renamed workspaces work without new marketing config entries. The platform's featured workspace is selected by `marketing.featured_teacher` and can resolve a reserved alias. The existing marketing content file remains available as initial-template/configuration source; production public responses do not fall back to fictitious teacher content. Public course outlines are empty until a separate public-course workflow is implemented; private assessments are never repurposed as marketing cards.

The public call link uses only the explicitly supplied `public_contact_phone`; the owner login mobile and optional private email are never copied into the public DTO.

Slug changes are now explicitly admin-managed, superseding the earlier immutable-teacher-slug V1 proposal. Previous names resolve directly to the current tenant rather than creating redirect chains. Safe public page/login GETs redirect with 301; authenticated same-tenant private GETs use private/no-store 302 responses. Cross-tenant private access is rejected before an alias redirect. Query strings are not forwarded, and mutation requests on old names return 404 without replay. Student slugs remain tenant-specific; authorized staff may edit them with permanent reservations and authorized redirects as documented in STUDENT_MANAGEMENT.md. Old names cannot be reused by any tenant, including the original tenant.

Avatar uploads accept only actual JPEG/PNG/WebP images, up to 2 MB and 1600 × 1600 pixels. SVG and caller-selected paths are rejected. Files use generated names under private `tenant-avatars/{id}/`; no storage symlink or imaging package is required. Controlled responses enforce tenant/publication permissions and `nosniff`. Failed database writes remove newly staged files, and successful replacement/removal deletes the previous file. Archive preserves the file but blocks public delivery. Back up the private image directory together with the database.

## Initial owner and configuration

The existing `workspace:initialize-first --admin=ID` command remains an explicit operator bootstrap with an independent generated password, never a GET/login side effect. It refuses canonical, previous and archived slug reservations.

An optional `InitialTeacherWorkspaceSeeder` is now called after initial admin seeding. It is disabled by default. To use it explicitly, configure `INITIAL_TEACHER_WORKSPACE_ENABLED=true`, an optional `INITIAL_TEACHER_ADMIN_MOBILE` (defaults to the configured initial admin mobile), and a strong independent `INITIAL_TEACHER_PASSWORD`. Workspace name/slug come from the configured featured marketing workspace. Invoke `db:seed --class=InitialTeacherWorkspaceSeeder` when the admin already exists. It never modifies a workspace whose canonical or previous slug is reserved. Remove the temporary environment password and rebuild cached config afterward. Existing initial-admin provisioning rules still apply when running the full default seeder.

## Verification and scope

- MySQL 8.4.13 fresh migration, rollback and rebuild: 48 tests passed. Follow-up auth/management checks passed 31 cases, including the added CSRF test, REST aliases, old-slug cross-tenant denial, phone validation and optional-seed idempotence.
- Database-free frontend HTTP tests: 17 passed. Their explicit test-only fixture catalog isolates presentation tests; MySQL integration tests use the real catalog.
- Full browser suite: all 32 scenarios passed, including real teacher creation, secret clearing, owner profile publication, bilingual/themed mobile and desktop layouts, existing demos and login flows. Test data and generated browser accounts were confined to an owned disposable database. Managed Windows test-server teardown required explicitly stopping only the verified temporary PHP process.
- Formatting, lint, TypeScript and production build passed. Existing production/local accounts were not replaced; no fictitious students or teachers were seeded into the application database.

This milestone implements teacher/workspace management and connects staff resource collections. It does not turn the existing student provisioning, assessment editing/grading, submission or attendance-preview mutations into real business workflows. Public contact forms remain explicitly mocked. Those actions retain their separate implementation/security milestones.
