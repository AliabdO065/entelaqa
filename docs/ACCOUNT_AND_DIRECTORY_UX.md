# Account and directory experience

Updated 2026-12-09.

- The shared header avatar opens an accessible Reka account menu with profile editing, password change and POST logout. The instructor menu retains existing restrictions; it does not grant portfolio/branding access. Header identity uses an allowlisted name from the current authenticated actor, never a workspace owner's identity for an assistant.
- Password and logout shortcuts are removed from sidebars and the student footer. Platform profile/settings stays directly below Overview and continues using its standalone editor.
- FilterBar retains immediate select/date filtering, 320 ms text debounce, composition handling and request cleanup. The caption and directory search-mode selector are removed. Search is on the left on desktop and first on mobile; filters wrap within the viewport.
- Shared preview tables sort before client-side pagination. Student, teacher, inquiry and finance directories sort in SQL before server pagination. DirectoryOrder and finance queries accept only server-owned columns/expressions and asc/desc, with deterministic ID tie-breaking. Relation/action columns that have no scalar ordering remain plain.
- Existing tenant and instructor scopes, Policies, bindings and pagination remain authoritative. The frontend never sorts only the visible server page.
- English content fields may be omitted or blank. BilingualInput supplies the matching authored Arabic before validation, including nested JSON content. Existing English, invalid types, field limits, Arabic requirements, forbidden fields and publication gates are preserved. No machine translation, credential change or data backfill is performed.
- Profile editors use a top section navigation. Public portrait motion is CSS-only and disabled with reduced motion. Forms share refined fields and dialog footers.
- Finance removes the directory shortcut; platform financial records remain distinct from tenant/student collections. Expenses keep explicit amount/date/category and use the selected category label when the optional description is blank.
- Inquiries retain private notes, revisioned updates and tenant inbox permissions, with clearer message cards and sortable list order.

No dependencies, migrations, account resets or changes to existing records are required.

## Verification

- Frontend PHP: 30 tests, 443 assertions passed.
- Migration-based isolated MySQL suite: 231 tests, 3,633 assertions passed, including optional English and allowlisted/scoped ordering regression tests.
- Foundation/workspace Chrome suite: 16 tests passed on the first run; the obsolete marketing orbit assertion was corrected and the responsive run interrupted by an asset rebuild was rerun after assets stabilized. Both affected tests passed on rerun (18 covered cases total).
- Focused Chrome checks used fictional teacher/student/admin accounts in an owned disposable schema: account-menu links, POST logout, SPA sorting, optional English, expense save, student portfolio save and platform settings save. Arabic/dark and English/light mobile screenshots were inspected alongside desktop views.
- Editor save actions live in the upper section navigation instead of covering form content at the bottom.
- Prettier, ESLint, TypeScript, Pint and the production build passed.
- Disposable schemas and temporary credential delivery files were removed; the application database was not migrated, reseeded or modified. No dependencies were added.

## Sidebar refinement (2026-12-15)

Account menus are non-modal to avoid document scroll-lock compensation moving the fixed sidebar. Desktop dashboard sidebars toggle between 252px and an 80px icon rail, with synchronized content spacing, accessible names/tooltips, RTL and reduced-motion support. Collapse state is presentation-only, retained in memory between SPA visits. Mobile retains the existing drawer; student portals retain their horizontal navigation. No authorization or stored account data changes.

## Identity and simpler student search (2026-12-15)

The account menu begins with the current actor portrait/name and uses Profile consistently; owner/student profile destinations and instructor restrictions remain unchanged. ProfileAvatar provides a decorative ring, image-error initials and reduced-motion-safe interaction. A missing student portrait never falls back to the workspace owner photo. The private portfolio editor adds an own-image identity header and a direct visual-identity anchor without publishing draft images. Student directories use one debounced all-fields search (including existing server-side group/grade matching), status and authorized workspace context; group/grade selects and stale outgoing filter values are removed. No schema, authorization, public exposure or persistence changes.

Verification for this refinement: TypeScript, ESLint and the production build passed. Eight Chrome UI tests passed using browser-only fictional props (not authenticated authorization tests), covering role-specific menu visibility/destinations, no teacher-photo fallback for students/admins, stable header geometry, Escape/focus restoration, one live student search, sidebar collapse and own-profile editor layouts. Owner/student screenshots were inspected in Arabic/light and English/dark at desktop/mobile widths. No application database records were changed.
