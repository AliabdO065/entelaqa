# Private workspace file library

Current implementation (2026-12-04): optional assistant accounts and per-teacher student/educational isolation are documented in [TEACHER_TEAM.md](TEACHER_TEAM.md). This supersedes earlier one-teacher-only/proposal wording; the single owner, separate admin guard and one-database boundaries remain.


The owner can upload a titled PDF/JPEG/PNG/WebP and an optional plain-text description. Every active student account with a profile in the same route-resolved workspace can list/search/download available resources. This first increment intentionally shares with the entire workspace, not specific groups/individuals; the upload dialog explicitly warns against sharing individual confidential reports. English content is not mandatory. No public portfolio, contact form, community attachments, video, external file service or student upload is introduced.

`learning_resources` (migration 000019) has id, non-null tenant_id, title(160), optional description, unique private path, original_name(180), MIME(80), unsigned size, optional uploaded_by_user_id and uploaded_by_admin_id (exactly one), timestamps and deleted_at. The user FK is composite tenant/account; admin uses the separate platform account FK. Tenant/id uniqueness and tenant/deleted_at/id index support scoped paginated lists. Rows/files survive archive; populated rollback refuses data loss. No seeded resources or account changes.

## Routes and protection

Inside existing identity middleware: `/{teacherSlug}/resources` and `/admin/tenants/{adminTenant}/resources` offer GET list / POST upload. `.../resources/{resourceId}/download` is GET attachment only. `.../resources/{resourceId}/archive` is a confirmed POST with restore boolean. All IDs query inside the route tenant, with LearningResourcePolicy for list/download/manage, current actor/version/status checks inside tenant-locked mutations, CSRF and actor/tenant/template mutation throttles. Students cannot upload, archive or view archived resources. The separate admin guard can inspect/manage an explicit tenant, never impersonate its owner.

Storage uses the existing private local disk with generic serving disabled, generated names and strict tenant/resource prefix checks. DTOs omit paths/actor identifiers. Downloads are attachments with octet-stream, nosniff, private/no-store and noindex; no public URLs or inline document previews. Title, description and filenames are escaped by Vue. File contents/names/titles never enter audit metadata: logs record resource/entity/action IDs only.

Allowed extensions **and** server-detected MIME are validated; executable/HTML/SVG/ZIP/Office/video are rejected. Maximum 5 MiB per file, 200 MiB per workspace including archived originals. Quota is checked under the tenant lock; a failed database save cleans up the newly stored file. Archiving does not reclaim disk: explicit retention/purge policy is deferred. This is type/size validation, not antivirus scanning or PDF sanitization; files must still come from trusted authorized staff. No scanner/cloud dependency is added.

Configure PHP `upload_max_filesize=5M` or greater, `post_max_size=8M` or greater, and matching web-server body limits. Restart the PHP runtime after changing its ini. Back up private storage together with database rows; do not add a public storage symlink for this library. If storage is missing, return a safe 404; administrative recovery is from backups. Unrestricted public distribution, notifications, replacements, download analytics and per-student confidential reports are outside this increment.

The dialog advertises the smaller of the 5 MiB application ceiling and the current PHP upload/POST allowance (with a multipart margin), and rejects larger client selections before sending. A runtime configured for 2 MiB therefore shows 2 MiB until its configuration is raised/restarted; it does not misleadingly promise a 5 MiB upload. Reverse-proxy limits remain an operator check.

## Future team compatibility

Read [TEACHER_TEAM_PLAN_AR.md](TEACHER_TEAM_PLAN_AR.md). No instructor accounts or permissions were implemented here. Adding a team requires assigning resource audiences and enforcing per-instructor scope before granting assistants library access. Existing files must retain an explicit shared-workspace meaning; never silently expose one assistant's private material to another's students.

## Executed verification — 2026-12-03

- The owned schema verifier successfully performed fresh migrations, the occupied username upgrade check, full rollback and rebuild including migration 000019. Its initial test run caught a minimum-size mistake for tiny valid images and two outdated student-dashboard 403 expectations; these were corrected to the existing approved own-profile redirects.
- Final full MySQL suite: **198 tests / 3,090 assertions passed**, including nine resource tests covering own-student access, staff-only writes, cross-tenant IDs/routes, archive/restore, executable/spoofed/oversized uploads, quota/confirmation, explicit admin context, guest protection, failed-save orphan cleanup and corrupt path denial. This final rerun used an owned empty schema recreated from installed CREATE TABLE definitions with foreign keys/CHECKs intact and fictional seeding; no application records were copied. All owned databases were dropped afterward.
- Frontend HTTP suite: **27 tests / 432 assertions passed**. Pint, ESLint, Prettier, Vue/TypeScript and production build passed. No dependency was added.
- Chrome checked the actual library and upload dialog at 390/768/1440px in Arabic/English and light/dark (12 combinations), with no horizontal overflow, clipped footer or runtime errors. Screenshots inspected at mobile/desktop. Browser review did not upload any files into application data; mutation integration uses the disposable MySQL/fake private disk tests above.
- Local application migration 000019 applied; account/credential signatures were unchanged by migration. Existing files, financial entries and public portfolios were preserved. No team role/account/schema changes were applied.

## Reports, own salary and meetings (2026-12-15)

See [ACADEMY_REPORTS_SALARIES_MEETINGS.md](ACADEMY_REPORTS_SALARIES_MEETINGS.md) for the additive schema, private reports/guardian boundaries, optional encrypted lesson links and owner-managed salary calculation/confirmed cash recording. An assistant can view only their own salary through the dedicated payroll path; general finance/team access remains denied. This supersedes historical exclusions only for these explicitly implemented modules.
