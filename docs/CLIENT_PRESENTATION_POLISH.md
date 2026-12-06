# Client presentation polish and short usernames

Local showcase update, 2026-12-03: the workspace/public portfolio previously displayed as عبد الرحمن محمود now displays **أكاديمية البيان / Al Bayan Academy**, with academy copy and text branding. The existing `abdulrahman-mahmoud` route/handle and independent owner account remain unchanged. The pre-existing سعيد card/photo was preserved, and three explicitly fictional presentation cards were appended: أحمد ياسين (Quran/Tajweed), مريم فؤاد (Arabic for non-Arabic speakers), عمر إسماعيل (Islamic studies). Public biography identifies the added members as demo examples. No accounts, credentials, academic records or team permissions were created/changed. Actual public title and all four cards were checked at 390/1440px without horizontal overflow.

Final login-address follow-up: all six existing local workspace canonical slugs were changed via authorized `ManageWorkspace::save` as the platform administrator to match their owner's safe public/login username. Quran now uses `/abdulrahman-mahmoud/login`, dashboard and nested educational routes. Old slugs stay permanently reserved and use existing safe-GET redirects, with no POST replay. Account IDs, tenant IDs, password hashes and session versions were compared and preserved; no data merge or global login was introduced. Real browser verification passed teacher login/eight management pages, student login/five pages/403 teacher-dashboard denial, all six login pages, legacy login redirect and Quran public page. Frontend PHP suite remained 22/409 passing. No application code, schema or dependency changes were necessary for this address update.

Follow-up requested route shape: canonical links are now `/{handle}` with no `@` or `/p/`, e.g. `/abdulrahman-mahmoud` and `/adam-williams`. The one-segment public router gives existing workspace slug reservations priority (including inactive/unpublished aliases), then resolves explicitly published portfolios. Existing `/@handle` and `/p/handle` remain compatible. System paths are excluded; portfolio edits reject system names and names reserved by other workspaces. A workspace and its own owner's matching portfolio may share the same presentation name. Existing workspace routes continue to resolve as before; no login or educational profile route becomes public. A later workspace reservation has priority over a colliding bare portfolio name, so the globally unique prefixed aliases remain a safe compatibility path. This does not introduce a cross-table global identity namespace.

Verification for this follow-up: added a MySQL regression for bare-name publication/hiding, redirects and system/workspace collisions; existing portfolio-path expectations now use the bare canonical URL. Updated frontend fixture catalogs keep database-free presentation tests database-free. Actual root teacher route, old `@` and workspace routes returned 200; unpublished student root returned 404. Build, lint, TypeScript and formatting were rerun; execution counts are recorded after the run completes.

Follow-up execution completed: full disposable MySQL suite **166 tests / 2,645 assertions passed**; Frontend PHP **22 tests / 409 assertions passed**. Root teacher portfolio rendered with contact at 390px and 1440px without horizontal overflow or browser runtime errors. Production build, TypeScript, ESLint, Prettier and Pint passed. Disposable database was dropped and its runtime/helpers cleaned; actual application accounts/publication states were preserved.

Implemented 2026-12-02 at the owner's request. Preserve the architecture in PERSONAL_PORTFOLIOS, AUTHENTICATION and the audited domain contracts.

## Visual changes

The real teacher overview now uses `TeacherOverview.vue`: personal portrait/name, four linked metric cards with distinct icons, the next dated lesson, defined 30-day attendance statistics, four focused management shortcuts and recent grades/activity. Duplicate metric captions and the repeated nine-button navigation row are removed from this overview; the sidebar remains the complete navigation. `StaffOverview` has an optional compact mode that avoids rendering duplicate attendance/lesson blocks. Admin workspace inspection and existing record pages retain their contexts.

The sidebar/header display the authorized workspace portrait where provided by the management DTO. Navigation icons now distinguish groups, sessions, tasks, grades and assessments. No chart/UI dependency or speculative metric was added. Existing RTL/LTR, light/dark and centered modal behavior remain.

## Public username routes

`GET /@{handle}` is a short public portfolio route using the existing globally unique permanent `portfolio_handles` reservations. It resolves tenant/account/publication on the server exactly like `/p/{handle}`. No new schema or public user directory is introduced. Old `/p` URLs remain valid, and historical aliases remain reserved; short-route aliases redirect to the current `/@handle` only after publication/lifecycle checks.

Teacher short profiles render the complete existing public teacher page with its contact form, public allowlists and recipient-bound anti-spam token. Student short profiles remain opt-in, private/no-store/noindex presentation pages; an unpublished student portfolio returns 404 even if the user is authenticated. Academic profiles, grades, exams, guardian data and QR authentication boundaries are unchanged. Short public usernames never authorize private data access.

Public DTO canonical paths and portfolio-editor links now use `/@handle`. The editor calls the globally unique handle a **public username**. It remains separate from tenant-scoped login usernames: saving a portfolio handle does not silently rename authentication identity or merge accounts. During this explicitly authorized local showcase update, the 42 existing tenant accounts' login usernames were aligned with their globally unique name-based portfolio handles; existing passwords were preserved, session versions incremented on login rename and no admin identity was changed. Duplicate natural names received a suffix rather than linking accounts.

### Quran showcase

- Public teacher: `/@abdulrahman-mahmoud` (also the old `/quran-studio` and `/p/teacher-6` aliases).
- Login remains `/quran-studio/login`; username `abdulrahman-mahmoud`, local password `123`. The previous login username `teacher6` is superseded; the phone still works.
- Students: `adam-williams`, `aisha-khan`, `yusuf-anderson`, `maryam-ahmed`, `ibrahim-ali`, `sara-rahman`; all retain local password `123` inside that workspace.
- Example student's public URL `/@adam-williams` becomes public only after that student publishes it. Their protected educational profile remains scoped/authenticated. Public teacher URLs do not expose student rosters.

No automatic publication, password reuse across linked identities, production data reset or domain purchase occurred.

## Corrected media setup

Visual inspection caught earlier showcase portraits saved under `showcase/...` while controlled teacher/student photo routes correctly required `tenant-avatars/{tenant}/...` and `student-photos/{tenant}/{student}/...`. This update copied those files into the allowlisted paths and corrected local data references for six teachers and 36 students. The route checks were preserved, not loosened. Portfolio images remain separate files. Browser checks now verify actual image decoding on the dashboard rather than assuming a URL means an image loaded.

## Verification evidence

- Disposable MySQL database created from schema only and fictional SampleDataSeeder, with no application identities copied. Full configured MySQL suite: **165 tests / 2,621 assertions passed**. Added short-route publication/privacy/alias regression. One existing collection-scoping test was made clock-independent by requesting November explicitly for November-dated fixture sessions; the failure after the calendar moved to December was not a tenant-filter defect.
- Frontend PHP suite: **22 tests / 409 assertions passed**. Prettier, ESLint, Vue/TypeScript, Pint and production build passed.
- Real local browser smoke: teacher overview at 360/768/1440px in Arabic dark and English light (six combinations), image decoding, no horizontal overflow, ten teacher routes and portfolio editor/footer/Escape; seven student routes and independent public username; five admin overview/directory/scoped-management routes; full short teacher profile/contact and 404 for an unpublished student. No browser runtime errors observed. Arabic desktop and English mobile screenshots were reviewed; corrected portrait screenshots were inspected again.
- The initial visual smoke exposed and led to the media-path correction. A contact-link assertion was corrected to set the intended locale before checking its English accessible name, then the whole smoke was rerun successfully.

This records the checks actually performed. It does not guarantee that all possible workflows, physical camera devices, hosting, email, backups, accessibility tools or load conditions are error-free. The existing deployment/physical-device acceptance requirements remain. No full historical schema rebuild or migration was needed for these changes.
