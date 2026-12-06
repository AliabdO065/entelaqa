# Live filters and profile editing

## Shared interaction contract

Read-only directory filters use `FilterBar.vue`: text input applies after 320 ms, select/date/checkbox changes apply immediately, and Enter remains supported. Composition input waits until composition ends. Pending timers and router listeners are removed on navigation/unmount. No mutation form is automatically submitted.

Filtered Inertia GET visits preserve state, focus and scroll and replace the current history entry. Server search allowlists, tenant scoping, pagination and Policies remain authoritative. Candidate pickers debounce private requests, cancel obsolete requests and discard stale responses. No private result persistence was introduced.

Tabs retain native route links and use Inertia navigation and short view transitions. Reduced-motion preferences disable transitions. Desktop academic and learning navigation use keyboard-accessible popovers; mobile uses expandable sections. Short viewports retain accessible vertical scrolling without a visible sidebar scrollbar.

## Full-page marketing editor

`/admin/settings` is a standalone platform marketing editor with section anchors and a linked save action. It retains the existing platform Policy, revision checks, upload validation and public/private allowlists. This is an explicit exception to centered create/edit management dialogs, like portfolio settings.

## Optional student interests

Migration `2026_12_05_000022_add_portfolio_interests.php` adds nullable JSON `portfolios.interests`. Each of at most 12 entries contains only a category (`hobby`, `sport`, `game`, `talent`) and bilingual name (80 characters per language). Arabic is required; omitted English falls back to Arabic. Existing saves omitting interests preserve their value.

Students edit their own interests through the existing revisioned portfolio action and Policy. Public output retains all publication and active-account/workspace gates. No student portfolio is automatically published; no interests or achievements are fabricated. Interests contain no academic records or private contact fields. Rollback refuses to discard authored interests.

## Verification

Owned disposable MySQL schema upgrade/down/upgrade and the full MySQL suite passed: 225 tests, 3,559 assertions. Frontend PHP suite passed: 28 tests, 436 assertions. Browser verification covers live filtering, SPA navigation, RTL/LTR, light/dark, narrow screens, marketing editor and self-published fictional student interests. Existing application records are not test fixtures.

The configured workspace Playwright suite passed all 11 tests (2.5 minutes). A separate authenticated browser check used an owned disposable schema for live filters, focus retention, academic flyouts, marketing settings and a fictional student's own publication. Screenshots were inspected at desktop and mobile sizes. Prettier, ESLint, TypeScript, Pint and the production build passed. Earlier browser reruns were interrupted by concurrent build/server teardown; the final run used a dedicated owned server with no concurrent build and completed successfully.

Local migration 000022 was then applied additively. In-memory before/after comparisons confirmed existing account, publication and educational rows were unchanged. Temporary databases and helper/runtime files were removed; fictional screenshots remain ignored local QA artifacts. No dependencies or credentials were changed.
