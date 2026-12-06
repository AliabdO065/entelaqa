# Student management

Current implementation (2026-12-04): optional assistant accounts and per-teacher student/educational isolation are documented in [TEACHER_TEAM.md](TEACHER_TEAM.md). This supersedes earlier one-teacher-only/proposal wording; the single owner, separate admin guard and one-database boundaries remain.


Presentation update: the student directory exposes confirmed Archive/Restore per row as well as existing bulk actions. Add/edit forms are centered popups. Archiving retains history; use the archived-status filter to restore. See [MANAGEMENT_DIALOGS.md](MANAGEMENT_DIALOGS.md).

Student creation/edit/CSV now supports an optional canonical per-tenant username, included in private credential responses and own/staff account views. CSV detects case-normalized username duplicates; blank values generate an identifier. Rename authorization/session revocation and the shared country-selector phone control are documented in [PHONE_AND_USERNAME_LOGIN.md](PHONE_AND_USERNAME_LOGIN.md), superseding historical phone-only credential/CSV-header lists below.

The student root/overview now uses the connected dashboard, and task navigation reaches real student progress and durable assignments. See [STUDENT_PORTAL_AND_TASKS.md](STUDENT_PORTAL_AND_TASKS.md). Staff profile management and account/password/media privacy remain intact. Historical deferred task notes below are superseded.

Academic organization now extends enrollment handling: [ACADEMIC_ORGANIZATION.md](ACADEMIC_ORGANIZATION.md) documents shared capacity/conflict validation, future roster updates and student restore checks used by student edits, bulk actions and imports. These rules supersede the earlier roster-update restriction below: past snapshots remain fixed, while future scheduled eligibility is maintained explicitly with withdrawal markers.

Implemented student account management reuses the approved bilingual dashboard and student layouts. The fictional `/demo/*` screens remain separate and never write real records. No dependency was added.

## Requirement audit

The implementation was reviewed against all twelve requested features and credential requirements. These are real database-backed routes, separate from the fictional demos.

| Requested feature | Implemented evidence |
| --- | --- |
| 1. Create, edit, archive, restore | `ManageStudent::save/operate`; atomic user/profile lifecycle and history preservation |
| 2. Search name, phone, slug, group, grade | Scoped predicates in `StudentManagementController::index` |
| 3. Account and workspace filters | Status filter for staff; explicit workspace selection on the global administrator directory |
| 4. Paginated, selectable table and bulk actions | Server pages of 15; current-page selection; confirmed archive, restore, group replacement and credential reset |
| 5. Minimal quick-add dialog | Centered popup; required Arabic display name and mobile; English name and further details optional |
| 6. Excel-compatible CSV | UTF-8/BOM preview, per-row errors, duplicate detection, exact-file confirmation and a single import transaction |
| 7. Multiple groups | Tenant-validated group IDs with preserved enrollment history |
| 8. Unique editable student links | Opaque generated default, tenant uniqueness, reserved system names and permanent old-link reservations |
| 9. Protected student profile | `/{teacherSlug}/{studentSlug}` with authorization before data or alias redirects |
| 10. Seven profile tabs | Overview, Grades, Exams, Attendance, Schedule, Tasks and Account; allowlisted real records and publication gates |
| 11. Optional guardian contacts | Encrypted fields exposed only in authorized staff DTOs |
| 12. Personal profile and private photo | Biography and private image upload/removal; authenticated, Policy-protected photo delivery |

New passwords are random and hashed, returned once through non-cacheable JSON, copied explicitly, and never retrievable later. Manual WhatsApp opens a conversation without putting the password in its URL. Confirmed resets require the operator's current password, revoke previous student sessions through `auth_version`, and require first-login password change. Bulk imports use the same one-time credential view without persisting plaintext inventories. Students can change their own password through the existing protected password screen. Cross-tenant/peer profile access fails with safe 403/404 responses.

Academic tabs provide private record views; creating/grading/taking exams, assigning/submitting tasks and recording attendance are separate workflows rather than an implied part of this student-management request. CSV limits and media restrictions are documented below.

## Upgrade and data

Run the normal `php artisan migrate` command. Never refresh the application database.

Migration `2026_11_08_000006_add_student_management` adds nullable `grade_level_id`, `biography`, encrypted guardian name/mobile and private `photo_path` to `student_profiles`. The grade-level foreign key includes `tenant_id`. `student_slugs` contains required tenant and student IDs, an ASCII/binary slug, timestamps, a unique `(tenant_id,slug)` key and a composite student foreign key with restricted deletion. All existing canonical student slugs, including archived profiles, are backfilled. `StudentSlugFactory` supports fictional fixtures; existing student factories also reserve their canonical link.

The student's grade level is optional and independent of group memberships. Active memberships use the existing `enrollments` table. Replacing groups marks departed memberships with `left_at` and reactivates matching existing rows; it preserves first-join timestamps and never rewrites session roster snapshots, attendance, exam recipients or grades.

The latest product request explicitly supersedes immutable student slugs: authorized staff can change a canonical slug, but all old names remain reserved. Old profile GETs redirect only after the viewer is authorized for that student. Another student gets a safe 404 before any redirect. Phones remain unique within a tenant, including archived users. Students in different tenants remain independent identities.

Archiving atomically soft-deletes both account and profile, changes account status, clears remember tokens and increments `auth_version`. Restore reactivates the existing account/profile with its history and identifiers. Restore also increments the version, so sessions from before archive cannot revive. Workspaces that are suspended or archived can be inspected by administrators but cannot receive student mutations until reactivated.

## Routes and permissions

| Route | Contract |
| --- | --- |
| `GET /admin/students` | Admin-only cross-workspace directory; workspace/status/group/grade/search filters and pagination. Select an explicit workspace before creating, importing or performing bulk actions. |
| `GET, POST /admin/tenants/{adminTenant}/students` | Scoped staff directory and atomic account/profile creation. No impersonation. |
| `GET, POST /{teacherSlug}/students` | Owner-only directory and creation in trusted route context. |
| `PATCH {staffBase}/{managedStudent}` | Validated staff edit, safe slug reservation, account status/mobile rotation and optional private photo. |
| `POST {staffBase}/{managedStudent}/operation` | Confirmed archive, restore, group replacement or password reset. |
| `POST {staffBase}/bulk` | Same operations for 1–100 selected profile IDs, all in the target tenant; transaction is all-or-nothing. |
| `POST {staffBase}/import/preview`, `/import/confirm` | Bounded CSV validation followed by explicit, revalidated atomic import. |
| `GET /{teacherSlug}/{studentSlug}` and `/{section}` | Private profile with Overview, Grades, Exams, Attendance, Schedule, Tasks and Account tabs. Students see themselves only; owners see their own tenant. |
| `GET /admin/tenants/{adminTenant}/students/{managedStudent}/{section?}` | Administrator management view under explicit tenant context. |
| `GET {profileBase}/photo` | Authorized private file response; no public storage link. |

`staffBase` is `/{teacherSlug}/students` or `/admin/tenants/{adminTenant}/students`. All routes use existing session guards, CSRF middleware and student Policies. Nested profile IDs bind with an explicit tenant predicate, including archived rows. Critical actions recheck the current actor and workspace while holding a tenant row lock. Group and grade IDs are validated within the same workspace, with database composite keys as a second boundary. Role/tenant/user IDs, password hashes, session versions and storage paths cannot be assigned through forms.

Profile DTOs are allowlisted. Students never receive guardian contact fields, teacher notes, photo paths, password hashes, other students, question keys or unreleased marks. Student grade reads require both per-result and assessment result publication; task/exam reads require an active assignment and publication. Upcoming classes use explicit roster membership. Timelines and directories paginate on the server. Empty sections represent real missing data, not fixtures or a claim that exam/task workflows exist.

## Credentials and sharing

Account creation generates an independent 28-character cryptographically random temporary password. Laravel hashes it before storage. Creation, import and reset return only the newly generated secrets in a dedicated private/no-store JSON response, never Inertia props, flash/session state, URL parameters or logs. No endpoint can retrieve an existing password. Losing the response requires a fresh reset.

The credential component holds secrets in transient Vue refs only. Dismissal, navigation, unmount and stale asynchronous responses clear/discard them. Copy includes name, phone, temporary password and tenant login URL. WhatsApp is optional and manual: the link opens only the phone conversation, with no password/message in the URL; the staff member explicitly copies and pastes the content. The application sends no messages.

Reset requires an explicit confirmation and the current authorized staff member's password, with route throttling. It changes only the selected student account's hash, sets `must_change_password`, increments `auth_version` and clears remember tokens. Existing authentication middleware rejects old versions on their next request regardless of the session backend. Students use the existing own-password change screen, including current-password validation and first-login enforcement. No cross-tenant/admin password is reused.

## CSV protocol

Use CSV UTF-8 (Excel's CSV UTF-8 export; optional BOM), comma separators, at most 512 KB and 200 nonempty student rows. Required headers: `name_ar,mobile`. Optional headers: `name_en,slug,status,grade_level_id,group_ids,guardian_name,guardian_mobile`. Group IDs are separated by `|`; the dialog lists target-workspace group and grade IDs. Names in both scripts are supported; blank English name falls back to the supplied name. Phone normalization is shared with login, including Egypt defaults and explicit international numbers. Unknown/duplicate headers, invalid encoding, malformed rows, same-file duplicates, reserved links and existing/archived identity collisions are rejected. No implicit updates or password columns are accepted.

Preview creates no accounts and returns per-row validation results plus an encrypted, authenticated 10-minute token containing only file digest, target tenant, actor identity, expiry and nonce. Neither CSV uploads nor preview payloads are retained by application code; PHP's temporary upload is discarded after the request. Confirm resubmits the exact file and token, checks actor/workspace/hash/expiry and explicit confirmation, then locks the workspace and validates every row again before saving. All student accounts, reservations, memberships and audits commit together. Concurrent directory changes are caught during revalidation; unique keys remain the final collision guard. Replaying a successful import fails because its phones/slugs are permanently reserved, and yields no old credentials. No queue, import tables, downloadable plaintext password inventory or permanent credential distribution store was introduced.

## Private files and operation limits

Photos accept actual JPEG/PNG/WebP images up to 2 MB and 1600×1600, stored under generated private `student-photos/{tenant}/{student}/` names. Policy-protected file responses use `nosniff` and private/no-store headers. Failed writes clean newly staged files; replacement/removal cleans the previous file. Archival retains history and photos. Optional guardian contacts use Laravel encrypted casts; preserve and protect the application key and backups. Production requires HTTPS and protected private storage/backups. Staff should upload only necessary profile data; uploaded photographs are not a substitute for identity verification.

Imports are deliberately synchronous and bounded. Larger batches, XLSX parsing, automatic messaging, public recovery, academic mutations and full photo editing remain separate scope. No payment, signup or QR authentication was added.

## Verification

`tests/Database/StudentManagementTest.php` covers creation/one-time secrets, encrypted guardians, multi-group assignments, cross-tenant targets, role escalation, aliases/collisions, archive/restore, password rotation/session invalidation, CSV preview/confirmation/replay/conflicts and student privacy. It follows the existing disposable-MySQL-only guard. Existing authentication and workspace tests retain their ownership coverage with the new student DTOs. Browser tests exercise actual creation/import and responsive bilingual/themed private views against fictional accounts in an owned disposable database.

Recorded verification, 2026-11-08:

- Repeat requirement audit: all 60 MySQL tests passed together with 1,035 assertions on a newly created disposable database after fresh migration, full rollback and rebuild. All 17 frontend HTTP tests passed again with 382 assertions; Prettier, ESLint, TypeScript, Pint and production build passed again. The application migration status confirms all six migrations are applied. Only documentation was updated during this repeat audit; no missing student-management feature required an application change. The runner removed its disposable database afterward.

- MySQL 8.4.13: fresh migration, complete rollback and rebuild passed. The MySQL suite passed 57 tests / 944 assertions; the expanded student suite then passed all 11 tests / 189 assertions, including three additional directory/bulk/admin cases. These runs overlap; they are not 68 distinct tests.
- Database-free HTTP suite: 17 tests / 382 assertions passed.
- All 36 distinct browser scenarios were verified. The full regression run passed 35 with one timeout during a prolonged runtime interruption; the affected responsive scenario passed on rerun. The CSV fixture was then made unique across repeat runs, and its final import/page-hide credential-clearing scenario passed. Both languages, both themes, narrow/mobile/desktop, first password change, actual import and private profile layouts were exercised; Arabic mobile and desktop screenshots were inspected after animations settled.
- Pint, Prettier, ESLint, TypeScript and the final production build passed. No dependency was added.
- Normal incremental migration was applied to the local application database. No sample students were seeded there and no existing account credentials were changed. The owned disposable database, its temporary browser secrets and temporary test servers were removed; the real application and local MySQL remain running.

## Account presentation update, 2026-12-03

The shared authenticated student header now receives only its own bilingual name and controlled photo URL through a lazy studentViewer DTO. It is limited to identity:tenant protected routes and an exact actor/route tenant match; public/admin/login pages receive null. The private photo controller and Policy remain authoritative. One bounded own-profile query is added independently of list size. Account screens display the existing saved portfolio handle at /{handle} instead of labelling the internal student slug as a share link. Missing/unpublished portfolios are explained; no portfolio is created or published automatically. Public portfolio handles remain independent of tenant login identifiers, and protected academic routes retain their existing scoped URLs. Student dashboard identity uses the login username instead of the internal profile slug.

CopyButton is reused beside account mobile, username, public portfolio URL and the teacher/student portfolio-settings URL. It copies full absolute URLs on explicit clicks, reports success/failure accessibly and stores nothing persistently. No credential copy changes or password disclosure were introduced. Pint, formatting, ESLint, TypeScript and production build passed; Frontend PHP 22 tests / 409 assertions, MySQL 170 tests / 2,724 assertions. Added coverage proves own-photo/header isolation, no private photo path in props, account handle selection and unpublished portfolio privacy. Chrome verified photo decoding across account/tasks and real clipboard username copying; English mobile and Arabic dark desktop screenshots were inspected. QA used a disposable schema-only database with fictional fixtures, removed afterward; application data was unchanged.
