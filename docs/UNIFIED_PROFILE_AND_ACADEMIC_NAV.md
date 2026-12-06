# Unified public editor and academic navigation

Implemented 2026-12-03 at the owner's request. No schema, account, password, role, academic record or publication state is changed simply by deploying this increment.

## One owner-facing public editor

The owner's `/{teacherSlug}/settings` GET now authorizes the same active owner and redirects to `/{teacherSlug}/portfolio/settings`. Existing history restoration of the old WorkspaceSettings component also forwards to this page, instead of reopening the old modal. Owner navigation no longer lists a second public-settings entry. Administrative provisioning/account controls and the existing authorized legacy PATCH endpoint remain compatible; they do not grant portfolio impersonation.

The full-page portfolio editor contains public name/headline/bio, visual identity, skills/services, presentation-only team cards, plus public contact details, experience, subject/grade labels, brand color and light/dark defaults. Fields use the existing phone control and public-field validation; login phones/emails/roles/credentials are never inferred or copied into public contacts. Students receive no workspace settings object or controls.

`workspace_settings` is an optional, strictly allowlisted owner-only extension to the existing portfolio POST. It is saved inside the existing tenant-locked, fresh-actor, own-portfolio Policy/revision transaction, with an additional tenant Policy check. A fingerprint over the editable public fields prevents stale editor saves from overwriting newer administrative/legacy changes (409). It is not an authorization credential. Failed portfolio updates roll back workspace changes too.

For this unified owner UI, one Publish portfolio control explicitly drives both portfolio publication and workspace public-page availability; disabling it hides public pages without suspending accounts. The new payload requires the two booleans to agree. Published saves synchronize name/headline/bio (and the old introductory copy) into the workspace's public presentation fields. Draft saves do not copy unpublished biography into a fallback public teacher page. Existing published-at scheduling and active-account/workspace/publication gates remain authoritative. Legacy portfolio clients omitting workspace_settings retain their previous behavior. No background data backfill or automatic publication is performed.

The owner display-name limit becomes 120 characters when synchronizing to the workspace; student names retain their existing 160-character limit. No slug, username, owner identity, credential or status edits are accepted through this extension. Portfolio image paths and public opt-in boundaries are preserved; existing workspace avatar assets are not silently reused or exposed as new portfolio uploads.

## Academic organization

The real teacher sidebar has one expandable Academic organization entry containing Groups, Lessons, Academic years, Terms, Grade levels and Subjects. Parent clicks toggle in place; child links retain their existing protected routes. The group opens for the current academic route, supports native keyboard interaction and aria-expanded/controls, and uses logical RTL spacing. Expanding it does not dismiss the mobile menu; choosing a child does. Independent admin/student navigation retains its authorized scope.

Academic pages now share a restrained header, actual filtered record totals, timezone context, compact section navigation, responsive definition tiles, clearer date/record identity, and group cards. Timezone details are collapsible; existing timezone mutations, archive confirmations, enrollment/capacity/history, recurrence generation, calendars, scoped queries and Policies are unchanged. Totals come from the existing authorized paginator, not invented metrics. No new backend academic queries or dependencies are introduced.

## Executed verification — 2026-12-03

- Full MySQL suite: **205 tests / 3,167 assertions passed**, including unified identity/contact transactions, settings redirect, owner/student isolation, injected fields, empty payloads, stale administrative edits and draft publication privacy. The final focused portfolio pass also passed **17 tests / 235 assertions** after owner prefill polish. Complete schemas were recreated in owned disposable databases with original foreign keys/CHECKs and fictional seeding; no application rows were copied, and all owned databases were dropped.
- Frontend HTTP suite: **27 tests / 432 assertions passed**. Pint, ESLint, Prettier, Vue/TypeScript and production build passed. No schema/dependency/lockfile change.
- Chrome verified actual owner save/public identity synchronization, legacy settings redirection, absence of the old modal, automatic academic expansion, keyboard Enter toggling, mobile drawer staying open on parent toggles and closing on child navigation, and student editor absence of workspace fields. Four pages (catalog/groups/sessions/editor) at 320/390/768/1440px in Arabic/English and light/dark: **64 page combinations** without horizontal overflow or runtime errors. Screenshots inspected on narrow mobile and desktop.
- Actual project content/accounts were not edited by this task. Existing academy branding/team cards, credentials, academic and financial history were preserved; browser mutations used only the owned QA database/private runtime. No remote deployment or new role permissions are implied.
