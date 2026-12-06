# QR cards and verified attendance

Current implementation (2026-12-04): optional assistant accounts and per-teacher student/educational isolation are documented in [TEACHER_TEAM.md](TEACHER_TEAM.md). This supersedes earlier one-teacher-only/proposal wording; the single owner, separate admin guard and one-database boundaries remain.


This milestone connects real private student cards and attendance to the existing Laravel/MySQL authorization and Vue design system. `/demo/*` continues to use fictional non-scannable illustrations; it does not mutate application records.

## Identity and access

Each student receives one active card when their profile is created. Migration `2026_11_08_000008_add_qr_attendance` also provisions cards for existing profiles without changing credentials. The QR encodes `APP_URL/{teacherSlug}/qr/{32-character random hex identifier}`. This short, opaque route resolves to the protected canonical student profile; no names, phones, passwords, sessions or sign-in tokens are encoded. Configure the canonical HTTPS `APP_URL` before distributing cards. Retained teacher-slug aliases continue to resolve; student slug edits do not invalidate the card identifier.

The identifier is public-facing identification, never authentication. Guests must authenticate before any resolution/private student data is returned. Students may open only their own card/profile. Owners may access their tenant's cards and attendance. Platform administrators use their separate guard and explicit `/admin/tenants/{id}` context; no impersonation is introduced. `StudentProfilePolicy`, `AcademicPolicy`, `AttendancePolicy` and tenant/nested bindings enforce these boundaries. Inactive accounts and suspended tenants retain the existing authentication restrictions.

Static cards can be photographed or shared. Every review screen warns that the teacher must verify the physical student's identity. No location, face recognition, device identity or proof of physical presence is inferred from QR possession. Student photos are served through the existing private authorized endpoint.

## Attendance lifecycle

1. An authorized owner/admin selects an actual scheduled lesson for an active group and confirms opening attendance. Defaults allow opening from 60 minutes before the lesson until 120 minutes after its end; a window lasts at most 60 minutes and never exceeds that closing limit. These server settings live in `config/attendance.php`. UTC storage and the lesson/tenant timezone remain unchanged.
2. The teacher scans with the browser camera, pastes the card URL/opaque identifier, or selects a student from the lesson roster. Camera use requires a secure browser context (HTTPS in deployment; localhost is permitted for development). Denied permission, missing camera/device support and insecure contexts offer translated manual alternatives. Video tracks stop on completion, explicit stop, navigation and unmount. Frames are decoded locally and are never uploaded.
3. Server lookup validates the actor, tenant, active window, unrevoked card, active student, current group enrollment and non-withdrawn session roster. It returns only identity/photo navigation, existing attendance and a short-lived encrypted confirmation ticket. Foreign URL origins/tenants and arbitrary profile URLs are rejected. Lookup never writes attendance.
4. The teacher chooses Present, Absent, Late or Excused, explicitly checks identity verification, then confirms. The ticket is bound to the actor, tenant, lesson, student, card version and window version, and expires in at most five minutes. The server revalidates all eligibility and authorization inside the transaction; closing/reopening the window, replacing the card, withdrawing enrollment or disabling the account invalidates pending eligibility.
5. An identical confirmation returns an idempotent already-recorded response. A different status requires the correction flow; rescanning never silently overwrites an existing record. Unmarked students remain unmarked, without automatic absence assignment.
6. Corrections require a reason, confirmation and the displayed expected revision. Stale changes return HTTP 409. Authorized corrections remain possible after the attendance window closes; the original record and all revisions survive. Withdrawn/archived students remain visible in historical staff reports.

Mutations use `AttendanceRequest`, CSRF, throttling, Policies and tenant-locked transactions, coordinated with existing enrollment/archive operations. Request tenant IDs, roles, sources and actor/timestamp fields cannot override server values. GET navigation, card printing, history and reports never mark attendance. Tickets are transient component state, cleared on navigation, never saved in URLs, Inertia history or browser storage. Private responses retain no-store headers. Activity logs contain entity IDs and action names, not identifiers, preview tickets, passwords or camera data.

## Schema changes

| Table | Added columns, constraints and relationships |
| --- | --- |
| `student_cards` | Required tenant and composite student-profile FK; 32-character ASCII/binary globally unique cryptographic identifier; nullable `revoked_at`; timestamps. Generated nullable `active_student_key` and unique `(tenant_id,active_student_key)` enforce at most one active card per student while retaining revoked cards. Tenant/student/revocation index supports scoped lookup/history. Identifiers are constrained to lowercase hexadecimal. |
| `class_sessions` | Nullable `attendance_opened_at`, `attendance_closes_at`, `attendance_closed_at`; unsigned `attendance_window_version` default 0. Closing/reopening invalidates older review tickets. |
| `attendance_records` | Unsigned `revision` default 1. Existing unique `(tenant_id,class_session_id,student_profile_id)`, composite session/student/roster FKs and server-selected owner/admin marker remain authoritative. |
| `attendance_changes` | Required tenant, composite attendance-record FK, revision, kind (`baseline`, `recorded`, `corrected`), nullable previous status, next status, source (`manual`, `qr`), nullable reason, occurred-at and timestamps. Exactly one owner user (composite tenant/role FK) or global administrator FK identifies the actor. Unique `(tenant_id,attendance_record_id,revision)` prevents duplicate history versions. Existing records receive a baseline snapshot at upgrade; this is not an invented earlier audit trail. |

Profiles have many cards (one active); attendance records have many changes. Cards and history preserve audit data and use restricted foreign keys rather than destructive cascade removal. New models include factories; existing profile creation provisions cards within the existing student-management transaction. Rotation locks the tenant/profile, revokes the active row and creates a new random identifier atomically. It does not alter password hashes, auth versions or authenticated sessions.

## Routes and UI

Unless specified otherwise, staff suffixes are available under `/{teacherSlug}` and `/admin/tenants/{adminTenant}` with the existing session middleware and tenant-scoped bindings.

| Method and suffix | Access / behavior |
| --- | --- |
| `GET /attendance` | Staff lesson directory, optional local-date filter, server pagination. |
| `GET /attendance/{attendanceSession}` | Authorized roster, window, camera/manual lookup and corrections; 25 rows per page. |
| `POST /attendance/{attendanceSession}/open`, `/close` | Confirmed window changes. |
| `POST /attendance/{attendanceSession}/lookup`, `/confirm` | Identity preview then explicit recording; authenticated-actor throttle of 120 requests/minute. |
| `POST /attendance/{attendanceSession}/records/{attendanceRecord}/correct` | Confirmed, reasoned revision; 30/minute throttle. |
| `GET /attendance/{attendanceSession}/records/{attendanceRecord}/history` | Authorized paginated actor/reason/status/time history, 20 revisions/page. |
| `GET /attendance/{attendanceSession}/report`, `/export` | Printable current roster page; full UTF-8/BOM CSV streamed in chunks of 200. CSV contains names, translated status/source and UTC marked time, without phones, guardian contacts or QR identifiers. Formula-leading names are escaped. |
| `GET /groups/{academicGroup}/cards` | Staff printable active group cards, 20/page; pagination bounds the rendered QR workload. Print each desired page explicitly. |
| `POST /students/{managedStudent}/card/rotate` | Staff-only confirmed replacement, 10/minute throttle. |
| `GET /{studentSlug}/card` | Teacher prefix only; authorized staff or the same student. |
| `GET /students/{managedStudent}/card` | Administrator tenant prefix only. |
| `GET /qr/{cardIdentifier}` | Teacher prefix only; authenticated, authorized navigation to canonical private profile. |

`StudentQr`, `AttendanceScanner`, `StudentCards`, `AttendanceSessions` and `AttendanceSession` reuse existing layouts/dialogs/pagination and typed contracts in `types/attendance.ts`. Real student profiles link to cards; groups link to group-card printing; scheduled lessons link to attendance; teacher navigation exposes Attendance and student navigation exposes their own QR card. Arabic/English strings are centralized, logical direction and light/dark tokens are preserved, and print CSS hides navigation/actions while keeping private-document notices. Reports label page counts; CSV exports the complete roster rather than only the displayed page.

## Dependencies and operations

Pinned MIT browser packages: [qrcode-generator 2.0.4](https://github.com/kazuhikoarase/qrcode-generator) for SVG encoding and [qr-scanner 1.4.2](https://github.com/nimiq/qr-scanner) for camera/image decoding with a lazy worker fallback. No Composer package, external QR service, image upload, job worker, Redis or database service beyond the existing MySQL deployment is required. Font/QR license notices are shipped in production build artifacts; the generator's upstream MIT license is retained in `licenses/` because its npm package omits the standalone license file.

Apply the incremental migration with normal `php artisan migrate`, never `migrate:fresh` against application data. Back up production first as part of normal release operations. Existing records/cards are preserved on deploy. Deploy behind correctly configured HTTPS and trusted proxies, set canonical `APP_URL`, and print/distribute cards only to authorized people. Changing the site origin requires reprinting existing QR images, although identifiers remain valid when manually entered.

## Verification

`tests/Database/QrAttendanceTest.php` contains 12 cases covering guest privacy, no GET attendance writes, explicit confirmation, cross-tenant cards/URLs/sessions/records, revoked/current eligibility, duplicate idempotence, student restrictions, actor-bound preview tickets, close/reopen/expiry/rescheduling, rotation without credential changes, four statuses, correction history/stale revisions, archived-student reports, database card uniqueness/composite boundaries and separate admin attribution. Final MySQL verification passed all eight migrations, fictional sample seeding, complete rollback, rebuilding and the full database suite (82 tests, 1,356 assertions), then removed its owned disposable database. The existing HTTP frontend suite passed 17 tests / 383 assertions. The application database received only the normal incremental migration, preserving its records.

`scripts/prepare-attendance-browser.php` inherits the existing strict disposable-MySQL guard and prepares fictional staff/student accounts and a current lesson only when explicitly invoked with private test credentials. `tests/frontend/qr-attendance.spec.ts` exercises a generated QR image round trip through the actual browser decoder, explicit attendance review/correction, revocation/guest privacy, simulated permission denial/missing camera, student restrictions, Arabic/English, light/dark, 360/1440 widths and print media. Physical device camera focus and paper scanning still require a real HTTPS device check; simulated camera denial is not a claim of hardware verification.

All five QR browser scenarios passed; the responsive/print scenario was also rerun with Arabic screenshots and inspected visually alongside desktop, mobile and print previews. Laravel Pint, Prettier, ESLint without warnings, Vue TypeScript checks and the Vite production build passed. QR packages installed with zero reported audit vulnerabilities. Temporary browser servers, fictional browser credentials and the retained browser database were removed after verification; the application server and persistent MySQL service remain intact.
