# Personal portfolios

Unified owner settings (2026-12-03): [UNIFIED_PROFILE_AND_ACADEMIC_NAV.md](UNIFIED_PROFILE_AND_ACADEMIC_NAV.md) makes the portfolio page the single owner-facing public-content/contact editor. Its owner-only optional workspace payload has atomic save/fingerprint checks and an explicit combined publication control; student self-publication remains independent.

Current editor/design extension (2026-12-03): [PORTFOLIO_AND_PROGRESS_UX.md](PORTFOLIO_AND_PROGRESS_UX.md) supersedes the historical dialog editor below. Editing is a standalone page; owners can add public presentation-only team cards. Account roles and the private teacher-team plan remain unchanged.

Latest requested link shape: `/{handle}` (for example `/abdulrahman-mahmoud`) is now canonical, without `@` or `/p/`. Existing workspace reservations retain routing priority and prefixed compatibility URLs remain supported. Public fields, student opt-in, lifecycle gates and protected educational routes are unchanged. See CLIENT_PRESENTATION_POLISH for collision behavior and verification.

2026-12-02 presentation update: canonical public links now use `/@{handle}`, with old `/p/{handle}` compatibility and unchanged permanent reservations/publication gates. The editor labels this a public username. Teacher short pages include the full existing public contact page; student content stays explicitly opt-in. See [CLIENT_PRESENTATION_POLISH.md](CLIENT_PRESENTATION_POLISH.md) for exact local login changes and verification.

Authorized extension, 2026-11-18. Teachers and students have a bilingual personal portfolio with a large typographic introduction, portrait/monogram, skills, offerings and lightweight motion. This is separate from the protected educational profile. No public registration, peer directory, messaging, payment or external media dependency was added.

## Identity and sharing

The owner explicitly approved public student portfolios **only after the student opts in**, and requested links without the teacher's name. The implemented address is `/p/{handle}`. Handles are globally unique, lowercase URL-safe names (3–40 characters); they are separate from per-tenant login usernames, teacher slugs and student private-profile slugs. A proposed handle is generated from the existing username privately, but is not reserved or published until saved. A collision suggests a different proposed handle, and submitted collisions receive translated validation errors. No accounts or credentials are linked across tenants.

All historical handles are permanently reserved. A published old-handle GET redirects to the current handle with no-store; unpublished/inactive portfolios return 404 before redirecting. Changing this public presentation address does not change login identity, password or sessions. One independent tenant account owns one portfolio; accounts in different tenants remain independent even for the same person. This provides independent-looking share links, not account portability across closed workspaces.

The teacher's existing `/{teacherSlug}` page now uses the portfolio design. Existing approved public branding/text/avatar supply its base content. Published custom portfolio content replaces that presentation; otherwise the existing public teacher content remains. No identity, qualifications, projects, testimonials or statistics are fabricated. Existing teacher contact forms and their destination/anti-spam contracts remain unchanged. The independent `/p/{handle}` view is a portfolio, not an educational portal or contact API.

## Editor and publication

Both roles have a **My portfolio** navigation item at `/{teacherSlug}/portfolio/settings`. The editor is a centered viewport-bounded dialog with a scrolling body, fixed action footer, keyboard focus return and private in-memory form state. It edits:

- Globally reserved public handle.
- Explicit bilingual public display name, headline (160 characters each) and biography (3,000 characters each).
- Up to 12 bilingual skills (80 characters/language).
- Up to six bilingual offerings (120-character title and 500-character description/language).
- Brand style: personal photo, custom logo or short name/initials (12 characters).
- A separately selected public image; optional removal; publish toggle.

Student portfolios start unpublished. Students alone edit/publish their own portfolio; teachers cannot publish a student's content for them. The existing private student photo is never automatically exposed or reused. Portfolio photo uploads explicitly describe their public visibility. JPEG/PNG/WebP only, 2 MB / 1600×1600 maximum; no SVG or remote image URL. Files are stored on the private local disk and served through controlled routes only. Failed saves clean up new uploads; replacement/removal cleans up old files after commit.

Drafts/answers are not stored in browser persistence or Inertia remembered state. Editor state clears on dismissal/navigation/pagehide. Publishing is explicit; there is no side effect from visiting a public route. Unpublishing immediately removes public page/image access (no-store); account suspension/archive or inactive/unpublished workspace also disables public access. Screenshots or downloaded copies made while public cannot be revoked.

## Boundaries and routes

| Route | Authorization |
| --- | --- |
| GET `/p/{handle}` | Public only for explicitly published portfolio, active account, active student profile where relevant, and active published workspace |
| GET `/p/{handle}/image` | Same publication/lifecycle gates, deliberately public portfolio image only |
| GET `/{teacherSlug}/portfolio/settings` | Current own active tenant account only |
| POST same | Form Request, own-account Policy, CSRF, scoped mutation limiter, optimistic revision |
| GET `/{teacherSlug}/portfolio/image` | Own-account Policy; permits private draft image preview |

The global handle lookup is an intentional public catalog lookup through a unique reservation; it resolves the tenant from that server-side record, never submitted tenant IDs. All subsequent reads/mutations retain tenant-aware predicates and composite FKs. Save locks the tenant, refreshes the actor, authorizes own ownership and checks the current revision in a transaction. Unique-key races become a safe handle validation error. Audit records contain actor/action/portfolio IDs only.

Public DTOs include only public name/headline/bio/skills/offerings, selected brand/image URL, generic role, public path/login link and existing allowed appearance tokens. They exclude account phones/email, IDs, guardian details, private photos/paths, grades, tasks, attendance, exam records and contact leads. No student lists or public search endpoint exist. Public portfolios are shareable but use noindex/no-follow and private/no-store headers; noindex is not authentication. Existing protected learner-profile/QR/academic routes retain their access controls.

## Schema migration 000017

| Table | Columns | Keys |
| --- | --- | --- |
| portfolios | id, non-null tenant_id, user_id, handle ASCII binary VARCHAR(40), name_ar/en and headline_ar/en VARCHAR(160), bio_ar/en TEXT, skills/services JSON, brand_mode VARCHAR(12), nullable brand_label VARCHAR(12), nullable private image_path, published boolean default false, revision unsigned integer, timestamps | Composite tenant/user FK; unique tenant/user, global handle and tenant/id; brand mode CHECK photo/logo/text |
| portfolio_handles | id, non-null tenant_id, portfolio_id, handle ASCII binary VARCHAR(40), timestamps | Composite tenant/portfolio FK; unique global handle and tenant/id; delete restricted |

`p` and `portfolio` become system paths. Migration refuses existing conflicting tenant/student slug reservations. No existing account or educational columns change. Rollback refuses any portfolio history; archive/unpublish rather than purge. Actual local application migration must follow a private backup and must not seed fictional portfolios.

## Design and checks

The shared `PortfolioCanvas` is reused by teacher and student public pages. Cairo/Inter, logical direction, existing indigo/emerald accents and saved light/dark preferences remain. CSS-only entrance/float/orbit motion honors reduced-motion, with no animation or chart dependency. The public layout uses explicit personal branding rather than the teacher workspace name for students.

Public sections with no supplied content are omitted rather than filled with invented text. The introductory action targets an available section, or the teacher contact form if that is all that exists. Choosing short-name mode hides any retained image from public props and its public endpoint; the owner can still manage/remove it privately.

`PortfolioTest` covers opt-in, safe public DTOs, global/permanent handles, independent login identity, ownership, tenant/role injection, publication/lifecycle, private/public image access, validation, stale edits, escaped text, teacher-home integration and composite foreign keys. `tests/frontend/portfolio.spec.ts` covers a real editor save, guest view, mobile/tablet/desktop in both languages/themes, contact navigation, keyboard footer/focus and reduced motion. Execution results are recorded after verification.

### Executed local verification

- MySQL 8.4: new migration up/down/up on an owned disposable database cloned from schema only, followed by fictional sample data. Full configured MySQL suite: **164 tests / 2,588 assertions passed**. After the final image-publication gate, fresh-actor adjustment and short-name image-privacy regression, portfolio tests were rerun: **8 tests / 111 assertions passed** (overlapping evidence, not additional unique tests).
- Configured Frontend PHP suite: **22 tests / 409 assertions passed**.
- Final Playwright portfolio run: **3 tests passed (3.0 minutes)**. Earlier harness failures came from setting preference cookies on about:blank and looking for the wrong English contact label; those selectors/setup were corrected and the full file rerun successfully. Views covered 360/768/1440px, Arabic/English, light/dark, actual save, guest data, contact anchor, footer visibility, Escape/focus return and reduced motion. Desktop English and mobile Arabic screenshots were visually inspected.
- Prettier, ESLint, Vue/TypeScript, production Vite build and Pint passed. No packages/lockfiles were changed.
- Existing local application database: private logical backup, then only migration 000017; user/admin password hashes and session versions remained unchanged. No fictional portfolio was seeded or student portfolio published there. The explicitly requested existing `sheko` teacher page was found unpublished and was published using its existing public content only; actual `/sheko` was then verified HTTP 200 with desktop/mobile rendering and no overflow. Empty content is omitted; the operator can fill it in the editor.
- Windows Playwright teardown again required stopping only the verified temporary PHP server on 8050 after its workers completed. Actual application/MySQL were preserved. Disposable QA database/runtime are removed after checks; screenshots/private backup remain ignored.

This is local feature verification, not certification of production hosting, recovery, content rights, physical devices or scale. Previous final-audit reports remain historical.


## December 2026 interaction update

See [Live filters and profile editing](LIVE_FILTERS_AND_PROFILE_UX.md) for the current shared filter/navigation contract, full-page platform marketing editor, optional student interests and additive migration 000022. Existing authorization and publication boundaries remain unchanged.


## Workspace-first branding

See [Workspace branding](WORKSPACE_BRANDING.md): tenant areas use their own published identity/profile link and a discreet platform footer credit. Public/private image and publication gates remain unchanged.

### Ownership identifier hydration (2026-12-16)

Portfolio tenant_id and user_id are explicitly cast to integers. A PDO result returning numeric foreign keys as strings must not cause the strict owner comparison to deny the account that owns its portfolio. PortfolioPolicy conditions are unchanged: own-account authorization, tenant/lifecycle gates, and exclusion of unrelated accounts remain authoritative. The regression forces string-hydrated keys, reproduces the pre-fix denial, and checks own owner access plus unrelated student and cross-tenant owner denial. This reproduces a driver-compatibility failure locally; production account/driver values have not been inspected.

Verification: pre-fix string-hydration regression failed at own-owner authorization; after the casts all 22 isolated MySQL portfolio tests passed (320 assertions), including unrelated-account/cross-tenant denial. Frontend HTTP suite: 38 tests / 506 assertions passed; Pint and diff checks passed. No schema or account data changes.
