# Workspace-first branding

Teacher/academy areas display the route-resolved workspace identity instead of the platform masthead. The existing own public portfolio logo is used when published and active; text branding falls back to the workspace name/initials. The brand links to the owner's existing public portfolio, with the workspace public page as fallback. No publication or identity is changed automatically.

`WorkspaceBrand` emits only bilingual workspace name, short label, controlled public image URL and profile link. Tenant scoping is explicit. The published owner's presentation lookup intentionally bypasses instructor educational-roster filtering, without granting access to private owner portfolio fields or any educational records. Draft portfolio labels/photos are never included. Existing controlled image endpoints keep their lifecycle/path checks.

The shared `Brand` covers the desktop sidebar, mobile drawer/header, student layout, public login and teacher marketing navigation. Dashboard, student and authentication footers use a discreet translated “Powered by Entelaqa” link. Platform administration and platform marketing retain their own branding. Existing public portfolio footers retain their platform credit.

Browser tab titles use workspace identity; public personal portfolios use their own presentation name. Favicons use the controlled public image or a neutral educational icon, rather than the platform mark. No private image, new upload surface, schema change, account update, global login, custom domain or deployment is introduced. Branding is edited through the existing own portfolio editor.

Unpublished public profiles remain unavailable. Clicking a profile link never bypasses publication or authentication gates.

Verification: full disposable MySQL suite passed (226 tests / 3,584 assertions), including workspace identity scoping and draft exclusion. Frontend PHP suite passed (28 tests / 436 assertions). Authenticated fictional browser checks passed for owner/student/login, image decoding, own profile links, titles/favicons, platform-only footer credits, Arabic/English, light/dark and 320/390/1440px widths; screenshots were visually inspected. Admin/platform marketing identity was checked separately. Prettier, ESLint, TypeScript, Pint and the production build passed. QA required a fictional singleton site setting and a PNG fixture independent of GD; temporary schemas/runtime were removed. No application records, account credentials, publication states, dependencies or database schema changed.
