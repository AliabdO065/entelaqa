# Frontend foundation

Final audit update (2026-11-09): [STAGE_COMPLETION_MATRIX.md](STAGE_COMPLETION_MATRIX.md) and [FINAL_ARCHITECTURE_SUMMARY.md](FINAL_ARCHITECTURE_SUMMARY.md) are the current implementation inventory. Older milestone/future-tense statements below are historical and do not override the delivered domain contracts. Deployment and remaining environment gates are in [DEPLOYMENT.md](DEPLOYMENT.md) and [OUTSTANDING_ISSUES.md](OUTSTANDING_ISSUES.md).

Implementation scope: visual foundation, fictional data and client-only interactions. The earlier architecture/database documents remain the contracts for future business implementation.

This document records the initial foundation milestone. The subsequent public marketing task extends these surfaces; current routes, form boundaries and teacher configuration are documented in [PUBLIC_MARKETING.md](PUBLIC_MARKETING.md). Measurements and test counts below describe the original foundation build.

The staff/student preview milestone is documented in [WORKSPACE_PREVIEWS.md](WORKSPACE_PREVIEWS.md). It extends the original read-only section tables with shared domain components and explicitly local demonstration dialogs. A subsequent schema milestone now provides persistence structures ([SCHEMA_IMPLEMENTATION.md](SCHEMA_IMPLEMENTATION.md)); production identity and domain workflows remain unimplemented, and no UI is connected to those records yet.

## Finished surfaces and components

- MarketingLayout: editorial hero, custom classroom preview, three benefits, teaching philosophy and demo entry points. Shared brand, responsive navigation, theme and locale controls.
- DashboardLayout: fixed desktop sidebar, accessible mobile drawer, workspace header, page heading, four stats, schedule agenda, a lightweight CSS attendance chart and a responsive student table. Section routes demonstrate the same shell with read-only groups/schedule/exams/tasks/grades fixtures.
- StudentLayout: compact horizontal navigation, next lesson, learning prompt, own tasks and released grades. Task actions explain preview scope rather than pretending to submit coursework.
- Shared requested components: AppSidebar, Header, MobileNav, StatCard, DataTable, EmptyState, LoadingSkeleton, ConfirmDialog, PageHeader, FormField, StatusBadge and ThemeSwitcher. Supporting Brand, LanguageSwitcher, OrbitIllustration, SessionAgenda, AttendanceChart and StudentTable keep pages focused.
- DataTable supplies search, optional select filter, pagination, locale-formatted counts, desktop table/mobile cards, named cell slots, accessible caption and resettable empty state. Its current pagination is client-side over small fixtures; production must use server pagination.
- FormField uses unique linked labels/help/errors and preserves input. ConfirmDialog and MobileNav use Reka focus trapping, dismissal and restoration. ThemeSwitcher uses a keyboard-accessible native button for one-click light/dark switching. Button is an adapted local shadcn-vue source component.

## Preferences, translation and design

One typed dictionary contains actual Arabic and English UI copy with compile-time key parity. Runtime locale change immediately updates text, root `lang/dir` and Reka providers/portals. Initial HTML locale is server-allowlisted from a guest preference cookie. Text/number presentation uses native `Intl`; fixed demo content has bilingual names and labels.

Only locale/appearance preferences persist in same-site cookies. No records, forms or answers persist in localStorage, sessionStorage or history props. A tiny first-paint script applies the saved light/dark choice before Vue mounts, defaulting to light. The shared icon button toggles immediately; device appearance is ignored. Future authenticated preference precedence and validated server mutation endpoints remain part of the identity milestone.

CSS semantic tokens implement navy/indigo/emerald in both themes, with separate readable success/warning/text-link colors. Cairo/Inter WOFF2 subsets are local assets. Layout uses logical properties, visible focus, reduced-motion behavior, 44px primary controls and mobile cards. The demo brand and SVG atom/book motifs require no stock photography, chart library or image service.

Formatted numeric quantities use the `numeric-value` isolation/override utility so Arabic-digit fractions keep numerator/denominator order even inside RTL paragraphs. Keep prose outside this numeric-only utility. Confirmation dialogs explicitly restore focus to their invoking control, and shared visual components merge class overrides with `cn` so responsive visibility and absolute positioning remain reliable.

## Runtime and dependency choices

Stable Laravel 13/Inertia 3, Vue 3, TypeScript, Tailwind 4, Vite integration, Reka and shadcn-vue conventions. The official kit snapshot is pinned for provenance; application package versions resolve through the included Composer/npm lockfiles. Optional kit authentication, passkeys, AI/tool integrations and database schemas are excluded for this stage. SSR is disabled. Public Vue/Inertia rendering is now the user's explicit direction, documented in ARCHITECTURE.md and PUBLIC_MARKETING.md.

Use supported `@lucide/vue` rather than deprecated `lucide-vue-next`, and ESLint 10 with compatible Vue/TypeScript plugins. Narrow overrides select patched minimatch 11 for the development-only glob matchers in ESLint, its config-array and TypeScript ESLint. Their used APIs are `minimatch(path, pattern, { dot: true })` and `new Minimatch(...).match(...)`; they do not use the APIs removed in 11. See the [upstream minimatch changelog](https://github.com/isaacs/minimatch/blob/main/changelog.md). Remove these overrides when upstream selects a patched dependency directly. Run lint/type checks after any dependency update; never apply broad forced audit fixes.

## Boundaries and follow-up

The prototype does not claim tenant security based on hidden menus. `/demo/*` is local/testing-only and guarded server-side. Public teacher/login presentation was added in the subsequent marketing stage; protected admin/student-record and mutation routes remain absent. `demo` is part of the central ReservedSlugs registry. No database was created or migrated. Do not attach real records to fixture adapters; implement scoped queries and Policies first.

Before production: implement the identity milestone, production marketing SEO decision, contact backend, tenant account flows, server pagination and real assessments. Review the full accessibility/performance budgets against deployed pages; automated overflow/focus/interaction checks are evidence, not a WCAG certification. Preview fixtures may intentionally use smaller text in illustrations; all actual input controls use readable sizing.

## Verification completed on 2026-11-07

- Prettier formatting/check, ESLint with zero warnings, Vue TypeScript check, Laravel Pint and production Vite build pass.
- Five Laravel HTTP tests pass with 72 assertions, without a database. These cover page rendering, production/flag gates, locale allowlisting and absent authentication/real-tenant endpoints.
- Six Playwright tests pass using local Chrome: preference persistence independently of OS appearance, table search/filter/pagination, mobile drawer focus/escape/navigation, form validation and dialog focus restoration, viewport matrix and screenshot capture. Arabic fraction rendering is verified using actual rendered numerator/denominator positions.
- The viewport matrix covers 320px, 390px and 1440px across Arabic/English and light/dark; default-light behavior and independence from device appearance are checked separately. Desktop/mobile English-light and Arabic-dark screenshots were inspected manually under ignored `.tools/qa/`.
- Composer manifest/platform checks pass. Composer and npm audits report zero vulnerabilities after the documented development-only overrides; the resolved npm tree contains no invalid overrides.
- Approximate initial JavaScript gzip transfer, including application entry/static imports/page: marketing 119 KiB, dashboard 128 KiB, student 129 KiB. Shared CSS is about 8.7 KiB gzip; all three WOFF2 font subsets total about 113 kB. Actual per-visit font transfer depends on locale.

The initial Vue marketing prototype exceeded the proposed 100 KiB public-JavaScript budget. Authenticated-page, CSS and font budgets were within their initial targets. The user subsequently chose Vue/Inertia public pages explicitly, so a Blade conversion is no longer the default remedy; review public runtime/dictionary loading and indexing strategy before launch. No LCP/INP/CLS or hosting capacity claim is made from these local checks. Temporary starter downloads, package-cache artifacts and old dependency trees have been removed; the working portable PHP runtime and QA screenshots are retained locally and ignored.
