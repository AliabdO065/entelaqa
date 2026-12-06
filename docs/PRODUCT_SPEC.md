# Product specification

Current implementation (2026-12-04): optional assistant accounts and per-teacher student/educational isolation are documented in [TEACHER_TEAM.md](TEACHER_TEAM.md). This supersedes earlier one-teacher-only/proposal wording; the single owner, separate admin guard and one-database boundaries remain.


Private workspace file sharing is an approved extension: [LEARNING_RESOURCES.md](LEARNING_RESOURCES.md). PDF/image resources are shared with active students behind authentication, not public attachments. The independent teacher-team request is planned only in [TEACHER_TEAM_PLAN_AR.md](TEACHER_TEAM_PLAN_AR.md).

Authorized finance extension, 2026-12-03: teachers configure independent per-student monthly (default), per-lesson or full-course fees; the system derives dues and paid/partial/unpaid states from actual receipts, tracks categorized expenses and net cash, and preserves corrections/history. Administrators have a separate platform ledger and explicit tenant finance views. This authorizes tracking receipts, not collecting online payments. No financial sample data is inferred or seeded in the application. [FINANCE.md](FINANCE.md) defines the exact formulas, scope and invariants.

Brand update, 2026-12-03: the owner selected **انطلاقة / Entelaqa** as the platform display name, superseding Nextra and the unimplemented Darsna proposal. Apply the bilingual name to navigation, page titles, marketing copy, metadata and portfolio attribution. The proposed deployment domain is `entelaqa-hub.com`; this naming decision does not assert ownership or authorize purchase/deployment. Preserve local APP_URL, database names, saved preference keys and the existing session cookie. Historical audit names remain historical. Current tagline: “خطوتك الجاية تبدأ هنا.” / “Your next step starts here.”

Personal portfolio extension (2026-11-18): teachers/students can edit explicit bilingual skills, offerings, public introductions and photo/logo/short-name branding. Students must opt into publication themselves. Independent `/p/{handle}` links omit teacher names and do not alter tenant authentication. See [PERSONAL_PORTFOLIOS.md](PERSONAL_PORTFOLIOS.md).

Authorized 2026-11-18 extension: quick workspace polls (one changeable vote until closing, gated aggregate results) and weekly text challenges (one final answer, private staff review/feedback, no grades/ranking). See [POLLS_AND_WEEKLY_CHALLENGES.md](POLLS_AND_WEEKLY_CHALLENGES.md). Chat remains deferred.

Authorized 2026-11-17 extension: private workspace announcements and extracurricular activity invitations with bounded places, own-student RSVPs and a private staff roster. Public teacher contact fields provide call/email actions. See [COMMUNITY.md](COMMUNITY.md). Chat/comments, payments, attachments and automated notifications remain outside this stage.

Tenant teachers and students can now sign in using either mobile/password or a staff-managed username/password inside their workspace. Phone entry has a separate country selector, defaulting to Egypt. Platform administrators keep their separate mobile-only login. See [PHONE_AND_USERNAME_LOGIN.md](PHONE_AND_USERNAME_LOGIN.md); this supersedes historical phone-only tenant-login wording, with no public signup.

Public marketing and contact are now connected to the database. [PUBLIC_CONTACT_AND_SETTINGS.md](PUBLIC_CONTACT_AND_SETTINGS.md) is the current contract for public submissions, anti-spam, separate platform/tenant inboxes, encrypted staff notes, editable bilingual site/teacher branding, controlled photos and SEO. It supersedes historical mock-contact/config-only content notes below. Public signup remains disabled.

Student learning dashboards and individual/group task workflows are now implemented: see [STUDENT_PORTAL_AND_TASKS.md](STUDENT_PORTAL_AND_TASKS.md) for current privacy, progress-history and performance-summary behavior. Earlier planned task descriptions are superseded by that milestone.

Status: V1 specification. Initial inspection date: 2026-11-07. Subsequent milestones implement the schema, authentication, workspace/student management, academics, [QR attendance](QR_ATTENDANCE.md) and [assessments/grading](ASSESSMENTS.md). Existing fictional UI previews remain separate; other workflows below remain planned unless documented as delivered.

## Purpose and users

A premium, mobile-first educational platform for a teacher managing students, classroom activity and assessments. Launch with one workspace operated by the platform owner; build tenant boundaries from the first migration so independent teachers can be added later without moving to separate databases.

| Actor | Responsibilities |
| --- | --- |
| Visitor | View platform/teacher marketing pages; submit a contact inquiry; open workspace login |
| Platform admin | Create and manage teachers/workspaces and students, import accounts, reset credentials, manage public content and inquiries across tenants |
| Teacher owner | Manage their workspace, students, groups, schedules, sessions, attendance, tasks and assessments |
| Student | Sign in to one workspace and view only their profile and released educational records; complete assigned tasks and exams |

There is no public registration, teacher self-service onboarding or parent role. V1 has one owner per tenant and no assistant-teacher role. Admins create owners; admins and tenant owners can create/import students within their permitted scope. The first operator receives two independent identities: platform admin and owner of the initial tenant.

## Identity and navigation

- Login uses normalized international phone plus password within a teacher workspace. An identical phone in another workspace has an independent password, status and profile.
- `/` is platform marketing; `/{teacherSlug}` is a published teacher page; `/{teacherSlug}/login` is workspace login; `/{teacherSlug}/dashboard` is the owner dashboard; `/{teacherSlug}/{studentSlug}` is a private student profile; `/admin` is platform administration.
- Admin authentication is under `/admin/login`, with independent credentials. Tenant login does not authenticate an admin or another workspace.
- Student slugs are unique within a tenant and opaque by default. Authorized staff may edit them while retaining all previous links as permanent reservations. Teacher slugs are globally unique and may be changed by platform admins with permanent aliases. Archived slugs remain reserved.
- Phone uniqueness means one account per phone per tenant. Shared family phones cannot identify multiple students in the same tenant in V1; this is an onboarding constraint, not a reason to fabricate phone numbers.

## V1 capabilities and acceptance criteria

| Area | Required behavior |
| --- | --- |
| Public pages | Bilingual platform and teacher content, clear login/contact links, responsive pages and crawlable metadata. Only published teacher fields are public; no student directory. |
| Contact | Real platform/teacher inquiries: required name, normalized Egypt-default/international mobile, student/teacher/parent/other type and message; optional email. Server validation, CSRF, honeypot, recipient-bound tokens, shared limits and separate private inboxes are implemented. Status and encrypted private notes are staff-only. Retention needs an owner-approved operating policy. No account is created. |
| Provisioning | Admin creates tenant and owner atomically. Admin/owner creates students individually or through validated UTF-8 CSV preview and import. Row errors are understandable in both languages. |
| Credentials | Generate temporary passwords securely, show once, require first-login change. Reset generates a replacement, revokes sessions and is audited. Existing passwords cannot be retrieved. No SMS service or public password-reset workflow in V1. |
| Profiles | Student sees personal details, own groups/schedule, released grades/results, assigned tasks and own attendance. Teacher-only notes and other learners' details are excluded. |
| Grades | Owner/admin enters manual grades against named assessments and maximum scores; validates bounds, controls release, and audits revisions. One authoritative assessment result per student records either a manual mark or a selected online attempt's final mark. |
| Exams | Assign immutable published snapshots to groups/selected students. MCQ, true/false and manually reviewed short answers are implemented. Server availability/duration, 1–10 allowed attempts and exact decimal grading apply. Highest fully graded attempt wins, earliest tie; preserve all attempts and publish results explicitly. Keys/rubrics never reach students. Close/archive or create a new draft version instead of editing used content. |
| Tasks | Publish bilingual group/individual assignments with description, optional instructions/due date and priority. Students update To Do/In Progress/Done; teachers inspect durable progress/history. Enrollment changes preserve assignments. Legacy text-submission rows are preserved separately; the current approved milestone adds no separate submission/review workflow or attachments. |
| Groups/scheduling | Students may belong to multiple groups. Owner defines weekly schedules in tenant timezone and generates dated sessions with explicit roster snapshots; supports cancellation and rescheduling. |
| Attendance | Owner/admin records present, absent, late or excused per roster student. Missing record means unmarked, never automatically absent. Corrections are audited. |
| QR | Student profile QR encodes only its protected URL. An unauthenticated scan leads to login and safe return. An authorized owner/admin can choose a session, verify student identity and confirm attendance. A student scanning any code cannot mark attendance. |
| Preferences | Arabic/English and one-click light/dark switching (light default, saved preference) available from launch, including guest, authentication, errors, empty states and admin UI. |
| Lifecycle | Archive accounts, tenants and educational structures; block archived identities from authentication and mutation while preserving history for authorized staff. |

Exam answers autosave while the attempt is open. The server enforces start/deadline, finalizes expired attempts from saved answers and never trusts a browser clock or calculated score. Students see grades/results only after release; release of correct-answer explanations is a separate teacher decision. Historical group changes do not alter existing assignment or session rosters.

## Quality and operating constraints

- One MySQL database, one Laravel deployment and static built frontend assets. No mandatory Redis, search engine, WebSockets, SSR daemon or object storage.
- Server-side pagination and selective props; text-first public pages; a small set of reusable UI components. Proposed budgets and accessibility acceptance live in [DESIGN_SYSTEM.md](DESIGN_SYSTEM.md).
- Minimize student PII: name, phone, profile slug and necessary educational history. No birth date, address, national ID or guardian records by default.
- HTTPS, encrypted off-host backups, access-controlled restore procedure and private storage are launch requirements. Never claim tenant separation without adversarial tests.
- Public marketing and login presentation use Vue/Inertia, following the subsequent explicit product direction. They share the existing design tokens and translation dictionary. No persistent Node/SSR service is required. Review public-page indexing, initial metadata and JavaScript budgets before launch.

## Outside V1

Payments/subscriptions, video hosting, live chat, public signup, public student profiles, parent portals, assistant roles, arbitrary exam question types, remote proctoring, attachments, native mobile apps, custom domains, cross-tenant account linking and automatic ownership transfer.

## Product decisions to revisit before their milestones

The current baseline selects Arabic, Africa/Cairo, Egypt-default/international phones, CSV-only imports, text-only task descriptions with explicit progress, and configurable 1–10 assessment attempts with reviewed short answers. The owner reconfirmed light/dark only during the final audit. Retention periods, jurisdiction/learner-consent obligations, shared-phone handling and expected peak concurrency need operator decisions before production; this document establishes no legal retention period. See FINAL_ARCHITECTURE_SUMMARY and PRODUCTION_CHECKLIST for the current implementation and release gates.

Brand verification, 2026-12-03: updated Arabic/English dictionaries, portfolio attribution, document-title branding, fallback description, local APP_NAME/VITE_APP_NAME, showcase seeder defaults and the existing site-settings singleton names (revision incremented). Existing session cookie was pinned to its previous value; local APP_URL, credentials, teacher/student identities and technical cookie/database names were preserved. Configured formatting, Pint, ESLint, TypeScript, production build and Frontend PHP suite (22 tests / 409 assertions) passed. Chrome checked the live local homepage in both languages, localized tab titles, absence of the old visible Nextra name and mobile/desktop rendering. No domain purchase, DNS change or deployment was performed.
