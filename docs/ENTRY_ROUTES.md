# Friendly entry routes and missing pages

Implemented 2026-12-03. These are safe GET navigation aliases, not a new authentication system.

- `/{teacherSlug}/login` and `/{teacherSlug}/admin` show the existing workspace login for guests; an authenticated same-workspace owner goes to their dashboard and a student to their own profile.
- `/{teacherSlug}/dashboard` retains all identity/status/password gates. Owners receive the teacher dashboard; students redirect to their own profile rather than teacher management.
- A published, active teacher's globally reserved portfolio handle can resolve the workspace when no canonical/historical tenant slug owns that name. Safe GETs redirect to the existing canonical workspace path. Student handles never resolve a teacher workspace. Unpublished handles do not create authentication aliases; direct canonical login remains available. Mutations at noncanonical aliases remain rejected, and no account/credential linking occurs.
- `/login` sends an existing web identity to its workspace login gate; otherwise it goes to the separate `/admin/login`. `/dashboard` goes through `/login`. `/admin/dashboard` is protected by the existing administrator guard and redirects to `/admin`. A teacher identity never grants platform administrator access.
- Unknown pages still return HTTP 404, private/no-store and noindex, without account data. The responsive bilingual missing-page presentation offers home/back actions and encouragement for both learners and teachers. The 403 and JSON/mutation contracts remain intact.

No database schema, account, credential or publication state changes are needed. Existing authentication/tenant Policies continue to authorize all actual destination pages.

Verification: 27 frontend HTTP tests / 432 assertions passed, including guest entry, independent admin guard, own-student routing, cross-tenant denial and temporary-password gating. Chrome checked the real teacher's three guest entry URLs and 404 at 390/768/1440px in Arabic/English and light/dark (12 combinations), with no horizontal overflow; mobile and desktop screenshots were inspected. TypeScript, ESLint, Prettier, Pint and production build passed. No database records were changed; the MySQL domain suite was not rerun for this navigation/presentation increment.
