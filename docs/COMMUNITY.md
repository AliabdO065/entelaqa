# Workspace community and activities

Input update 2026-12-03: English content is optional for community posts and poll choices. Blank English uses the corresponding required Arabic text, preserving both-language rendering without forcing duplicate entry. Effective poll choices must still differ; duplicate errors are localized and explain how to fix the choices. See POLLS_AND_WEEKLY_CHALLENGES for implementation/testing; historical wording requiring both languages below is superseded for this editor.

Extension 2026-11-18: the same board now includes quick polls and weekly text challenges. Their additional schema, visibility gates, immutable publication and private review contract are specified in [POLLS_AND_WEEKLY_CHALLENGES.md](POLLS_AND_WEEKLY_CHALLENGES.md). Existing announcement/activity behavior below remains unchanged.

Authorized product extension, implemented 2026-11-17. This introduces a private workspace announcement/activity board, not chat, comments, public registration, payments or attendance recording. Existing educational workflows and fictional demos remain separate.

## Product behavior

Owners and explicitly scoped platform administrators create/edit bilingual text announcements and activities. Forms open in the existing centered modal. A post can be a private draft or published immediately; archive hides it from students while preserving responses and audit history. Editing uses an optimistic content revision. Both languages are required, bodies are limited to 5,000 characters each, titles to 160 and locations to 200. There are no attachments, remote media, notifications or background workers.

An activity has a future start instant, optional bilingual location and optional capacity of 1–1,000. Students in that workspace see published posts only. They can choose Going, Interested or Cannot make it before the activity starts. Interested/declined do not reserve places; going reserves exactly one. Students can change their own response; a repeated identical request is idempotent, competing stale changes return 409. A full activity still accepts interested responses. The server checks publication, tenant, actor, deadline and capacity again under locks.

Confirmed places remain reserved even if an account is archived/suspended: silently freeing a place and then restoring the account could overbook it. Staff can see inactive account markers. Responses are intentions, not evidence of physical attendance, QR scans, task completion or payment. There is no automatic waitlist promotion or group-enrollment requirement; the audience is the teacher's workspace. Group-specific targeting and notifications are future work.

Students receive aggregate reserved-place counts and their own response/revision only. They never receive peer names, phones, participant records, private account contacts or guardian/staff fields. Authorized staff open a paginated private participant modal. Contact actions use only `tenants.public_contact_phone` and `public_contact_email`; there is no fallback to an owner's login phone/email. If both public fields are empty, the UI says contact details are not published. As of 2026-12-24 (owner request) the student contact block is labelled as the workspace support team, not an individual teacher; it still uses only these public workspace fields. Calls/email go through the user's chosen device application; no messages are sent automatically.

## Routes and authorization

The shared routes are protected by the existing session identity middleware and mounted under `/{teacherSlug}` and `/admin/tenants/{adminTenant}`:

| Method/path suffix | Permission |
| --- | --- |
| GET `/community` | Authorized workspace owner/student or explicit platform admin context; students get published posts only |
| POST `/community` | Active workspace staff; creates a draft/published post |
| POST `/community/{communityPost}/update` | Active workspace staff; current `expected_revision` |
| POST `/community/{communityPost}/archive` | Active workspace staff; current revision and explicit confirmation |
| POST `/community/{communityPost}/respond` | Owning active student only; own response is resolved from the session, never submitted student IDs |
| GET `/community/{communityPost}/participants` | Authorized staff only; 20 rows per page; no GET mutations |

`communityPost` bindings explicitly scope the numeric ID to the trusted route tenant. `CommunityRequest`, `CommunityPostPolicy` and `AcademicPolicy` gate actions; mutations refresh/re-authorize the actor inside transactions. Response writes acquire a shared tenant gate then an exclusive post lock. Staff writes acquire an exclusive tenant gate then the post lock. This preserves account/workspace lifecycle ordering and serializes last-place decisions. Audit actions append only actor/subject/status identifiers, never post bodies or contact details. Numeric mutation rate limits remain guard/actor/tenant/route-template scoped.

`community` is now a reserved system slug. The migration refuses an existing canonical/alias tenant or student reservation with that exact slug; it never renames or deletes an identity silently.

## Database changes: migration 000015

| Table | Columns and indexes |
| --- | --- |
| `community_posts` | `id`, non-null `tenant_id`, `kind` (announcement/activity), `status` (draft/published/archived), `title_ar/en VARCHAR(160)`, `body_ar/en TEXT`, nullable `location_ar/en VARCHAR(200)`, nullable UTC `starts_at`, nullable unsigned smallint `capacity`, nullable `published_at`, unsigned `revision`, nullable `created_by_user_id`, owner-role discriminator, nullable `created_by_admin_id`, timestamps. Unique `(tenant_id,id)` and feed index `(tenant_id,status,published_at,id)`. CHECKs restrict kind/status, positive capacity/activity date shape and exactly one author. |
| `community_responses` | `id`, non-null `tenant_id`, `community_post_id`, `student_profile_id`, status (going/interested/declined), unsigned revision, timestamps. Unique `(tenant_id,id)` and `(tenant_id,community_post_id,student_profile_id)`; count index `(tenant_id,community_post_id,status)`. |

Composite tenant-aware FKs bind each response to its post and profile, and tenant-owner authors to the same tenant with owner role. Platform authors have a separate admin FK. Deletes are restricted. Post archive retains responses; no purge endpoint exists. A schema rollback refuses non-empty community history. Factories contain fictional identities only; production/sample seeding does not publish posts automatically.

## Frontend and verification

`Community.vue` reuses DashboardLayout/StudentLayout, shared overlays, confirmation, fields and pagination; `CommunityRsvp.vue` reuses the same response controls. Real teacher/student navigation and the student dashboard link to this board; admin workspace management provides an explicit scoped link. Preferences, labels/errors and portal direction support Arabic/English and light/dark. Private participant requests abort and state clears on close/navigation/pagehide; text is escaped, no `v-html`, no private browser storage. The form clears on close; activity response controls expire in the UI, with server time authoritative.

`CommunityTest` verifies privacy, visibility, capacity/retries/revisions, account-state capacity stability, cross-tenant bindings/FKs, role and identity injection, archive history, deadline/announcement restrictions, guest protection and separate admin context. The guarded disposable `verify-community-concurrency.php` races two students for one place. `prepare-community-browser.php` creates fictional browser-only posts; Playwright covers real create/archive/RSVP/roster flows and both roles/directions/themes/breakpoints. Physical calls/mail delivery and future chat are not implemented or certified.

### Verified 2026-11-17

- Migration 000015 applied, rolled down on empty new tables and reapplied in an owned disposable schema copied without application records. Full historical rollback/rebuild was not rerun.
- MySQL: 148 tests / 2,322 assertions passed, including eight new community tests. Laravel frontend/security: 22 tests / 406 assertions passed. The new concurrent last-place probe accepted exactly one student with no duplicate response.
- TypeScript, ESLint, Prettier, Pint and production build passed. The final complete community browser run passed 3/3 cases (3.9 minutes), after correcting test harness selectors and isolating role login cookies. Tests themselves also moved to a fresh per-test tenant to avoid assumptions about previously prepared fictional activities. No unresolved application failure remains.
- Browser matrices covered 320/390/768/1440px, Arabic/English and light/dark for teacher/student. Screenshots wait for font loading/page entrance animation; representative desktop/mobile images were visually inspected. Keyboard trapping/restoration and clearing staff roster state on pagehide were checked.
- A private logical backup under ignored `.tools/local-setup/backups/` preceded applying only migration 000015 to local `othtas`. Existing user/admin password hashes and auth versions were verified unchanged. No fictional activity was published to application tenants; real boards start empty. The current local site on port 8020 returned HTTP 200. The disposable test database/runtime were removed after checks; screenshots remain ignored QA artifacts.

2026-12-19 update: community/activities enablement is administrator-controlled per workspace. Tenant reads and locked mutations reject disabled access; existing participation/history is preserved. Migration 000025 retains existing board availability; new application-provisioned workspaces default disabled. See WORKSPACE_UX_AND_ACCESS.md.
