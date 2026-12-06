# Portfolio editor, public team cards and task progression

Approved 2026-12-03. This increment updates presentation and own-student task controls; the private teacher-team/account plan remains deferred.

## Task progression

The shared `TaskProgressControl` shows To Do → In Progress → Done with completed checks. The primary button advances exactly one step using an explicit authorized POST and the current server revision. Done is terminal for the primary action; a separate Start again action intentionally reopens to To Do. Busy requests disable actions. Server-confirmed status/revision updates immediately and the existing parent reload refreshes history. Failure never fabricates completion. No automatic GET writes, teacher completion impersonation, progress inference or persistence was added.

The progress POST response now includes only the authorized assignment's existing allowlisted DTO. Its server revision, tenant bindings, own-assignment Policy, row locks and append-only transition history remain authoritative. Other statuses such as exam publication, attendance corrections, finance voids and account archival retain their explicit domain choices/confirmations rather than adopting an unrelated linear cycle.

## Standalone portfolio editor

`/{teacherSlug}/portfolio/settings` is now a full-page editor for both teacher and student, an explicit exception to centered create/edit dialogs. It has section navigation, visual identity, profile, skills/services, publication controls and a save action. Forms remain private in-memory and clear on navigation/pagehide; no remembered form, browser draft persistence or implicit publication is introduced. Existing globally reserved handles, optimistic saves and public/private image boundaries remain intact.

The public canvas retains the approved brand tokens and motion preferences, with a refined hero surface, shorter mobile portrait, balanced card layouts and desktop-only expanded section navigation. Public content continues to be real author-entered text, with no invented projects, credentials, results or testimonials.

## Public team presentation only

Owners can add up to eight presentation cards with a name (120), role/profession (160) and optional separately uploaded photo. This is not a user account, teacher membership, student assignment or permission grant. Students cannot create team cards or upload team images. The editor clearly asks the author to publish only people/images they have permission to show.

Migration 000020 adds nullable JSON `portfolios.team`. Each stored member contains a stable UUID, name, role and optional controlled image_path. Incoming member arrays allow only id/name/role/remove_image; clients cannot submit storage paths or image URLs. Old clients omitting team preserve existing cards. No existing portfolio is published or populated by migration. Populated team rollback refuses data loss.

Save remains tenant-locked, refreshes/authorizes the actor and checks account version plus portfolio revision. Public image uploads are JPEG/PNG/WebP, at most 1 MiB and 1600×1600 per team photo; generated private paths use `portfolio/{tenant}/team`. Replacements/removals retire previous images after commit; a failed save cleans new images. Audit stores IDs/action only.

Own previews use `/{teacherSlug}/portfolio/team/{index}/image`. Public images use `/p/{handle}/team/{index}/image` and require the existing public portfolio/account/workspace publication/lifecycle gates plus owner role and strict tenant/team path prefix. Only indices 0–7 bind. Public DTOs contain name/role/imageUrl, never internal UUIDs, storage paths, contacts or account identifiers. Text-only personal branding does not suppress team portraits. Unpublishing revokes the public team image routes too; private own previews remain authorized.

The separate [TEACHER_TEAM_PLAN_AR.md](TEACHER_TEAM_PLAN_AR.md) still governs future assistant accounts and student/finance isolation. Adding a public card does not implement that plan.

## Verification — 2026-12-03

- Full MySQL suite: **201 tests / 3,124 assertions passed**, including presentation-card ownership, student/forged-path rejection, public/unpublished images (including text branding), no account creation, photo removal and optimistic revision conflicts. Factory-based portfolio login fixtures now refresh database defaults before creating a session, so account-version checks represent actual session state.
- Additive migration 000020 up/down/up passed on an empty owned schema. QA databases used complete installed table definitions with foreign keys/CHECKs plus the new migration and fictional fixtures, not copied application rows; all were dropped after verification.
- Frontend HTTP: **27 tests / 432 assertions passed**. Pint, Prettier, ESLint, Vue/TypeScript and production build passed; no dependency/lockfile change.
- Chrome completed real team photo multipart upload/save/public image decoding, standalone editor (no dialog), and public/editor views at 390/768/1440px in Arabic/English and light/dark (12 combinations). No horizontal overflow/runtime errors. Student task controls advanced To Do → In Progress → Done, survived reload and reopened through the explicit action. Mobile/desktop screenshots inspected. Browser mutations were confined to the owned QA database/private runtime, not application accounts.
- Local migration 000020 applied; in-memory signatures confirmed existing account/credential and portfolio fields unchanged. No cards were auto-created or portfolios published by migration. Assistant memberships remain unimplemented.
