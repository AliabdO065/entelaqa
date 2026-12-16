# Centered management forms

Explicit owner-requested exception, 2026-12-03: personal portfolio editing now uses a standalone full-page editor for teachers and students. Other management dialogs remain centered. See [PORTFOLIO_AND_PROGRESS_UX.md](PORTFOLIO_AND_PROGRESS_UX.md).

The approved interaction is a centered popup for management create/edit forms. Tables, calendars, reports, profiles and detail views remain pages. Login, mandatory password change, public inquiry submission and student exam-taking keep their dedicated flows.

## Components and routes

- `PreviewOverlay.vue` supplies the shared Reka modal, Arabic/English portal direction, focus containment, Escape dismissal and invoker focus restoration. Its body scrolls independently within viewport margins. Nested dialogs receive a higher backdrop/content layer through `lib/dialog.ts`.
- `StudentEditor.vue` and the fictional `StudentDrawer.vue` now use this centered surface; the latter retains its legacy filename only. Teacher provisioning, academic definitions/groups/schedules/sessions, inquiry review, manual grading and attendance corrections already use the same surface.
- `RouteFormModal.vue` adapts existing route-backed task, assessment and branding/settings forms. Direct links still work; closing returns to the appropriate module, record or dashboard without browser-history assumptions. Task, assessment and platform settings save actions sit in a fixed modal footer and retain their native form association. Workspace profile save stays at the end of the scrollable form.
- Assessment preview can open over its editor. Closing the child returns keyboard focus to Preview, leaving the draft editor open. No answers or drafts are persisted in browser storage.
- Demo exam builder uses the same centered presentation and retains its fictional, non-persistent review behavior.

No backend endpoints, Policies, schema, account credentials or authorization rules changed for this presentation update.

## Teacher student lifecycle

At `/{teacherSlug}/students`, each authorized staff row offers Edit and Archive, or Restore for archived students. Archive/restore opens the existing confirmation flow and targets that row even when other rows are selected. Checkbox-based bulk actions remain available independently. Use the status filter to find archived students.

Archiving preserves the account's historical grades, attempts, attendance and slug reservations. It revokes access through the existing lifecycle action; restoration uses the established enrollment/capacity rules. Permanent deletion is intentionally absent. `/demo/dashboard/students` is a fictional preview and cannot archive real accounts.

## Platform oversight

1. Sign into the separate platform account at `/admin/login`.
2. `/admin` shows total, active and suspended workspaces, total students, quick actions and recent audited activity. Activity is a bounded recent feed, not online presence or a complete analytics history.
3. `/admin/teachers` searches, filters and paginates workspaces. Each entry includes its student and group counts, status and management link.
4. Open a workspace to enter `/admin/tenants/{id}` management context. Students, academics, attendance, assessments, tasks and inquiries remain explicitly scoped to that workspace. This never signs the administrator into a teacher account.

## Verification

`tests/frontend/management-modals.spec.ts` checks centered geometry at 320/390/768/1440px, both directions and appearances, keyboard containment/restoration, nested preview order, reachable fixed actions, and row-specific archive/restore when a different student is selected. Existing connected browser tests exercise actual create/edit saves and existing backend tests cover lifecycle authorization and history preservation. Run against disposable fictional fixtures, never real student records.

### Verified 2026-11-10

- Prettier, ESLint, TypeScript, production Vite build and Pint passed. No dependencies were added.
- MySQL suite: 136 tests / 2,063 assertions passed. Frontend Laravel suite: 22 tests / 406 assertions passed. Existing assessment/task concurrency probes also passed.
- All 66 distinct browser cases were covered successfully after focused rechecks. The first full run passed 62/66: two older matrices attempted to click preference controls behind an open modal, one parallel runner deleted another runner's trace artifacts, and one login assertion exceeded its original five-second wait under concurrent browser load. The matrices now set ordinary preference cookies before opening route dialogs, the final recheck uses a separate output directory, and the new helper allows 15 seconds for the authorized redirect. The six-case presentation recheck and final four-case lifecycle/focus/error-page recheck both passed. This was not a single all-green 66-case run.
- Visually inspected Arabic dark mobile and English light desktop student dialogs, mobile platform settings, mobile assessment/desktop task editors, and mobile/desktop demo builders. Long forms remain contained and fixed footer actions stay reachable.
- Verification used a newly owned, prefixed disposable MySQL database with copied table definitions and fictional fixtures, plus isolated runtime storage. Application accounts and educational data were not modified.

Primary changed sources: `PreviewOverlay.vue`, `RouteFormModal.vue`, `lib/dialog.ts`, `StudentEditor.vue`, `StudentDrawer.vue`, `StudentManagement.vue`, `TeacherManagement.vue`, `TaskEditor.vue`, `AssessmentEditor.vue`, `ExamBuilder.vue`, `SiteSettings.vue`, `WorkspaceSettings.vue` and bilingual dictionary entries. Existing assessment/marketing/workspace browser matrices were adapted to modal focus boundaries; a dedicated management-modal suite was added.

## Directory polish validation, 2026-12-03

Student rows now separate identity, groups/grade, status and actions. Search controls occupy two compact desktop rows. Shared native/demo/import and teacher tables use data-table; academic/attendance rows use data-list/data-row. ActionButton provides icon-only edit/archive/restore controls with native tooltips, translated accessible labels and 44px targets. Teacher workspace lifecycle icons, academic edit/lifecycle icons, lesson edit, profile edit and draft assessment/task edit retain existing authorization and route behavior. Add/Edit captions are shortened in real and demo student/teacher forms, and existing browser selectors were updated. Confirmation/publish/save controls remain explicit text. Shared button outlines/radii are consistent; Brand explicitly uses foreground color for reliable theme switching.

Configured formatting, ESLint, TypeScript and production build passed. Frontend PHP: 22 tests / 409 assertions. Disposable MySQL StudentManagementTest: 11 tests / 189 assertions, including lifecycle history/session revocation and ownership boundaries. Chrome verified student row bounds at 390/768/1440px in Arabic/English and light/dark, edit-dialog opening/Escape, teacher-confirmed archive/restore, academics list and admin teacher table. Mobile/desktop screenshots were inspected. Live public brand color was checked through light/dark/light switching. Temporary databases contained fictional fixtures and were removed; application accounts/data were preserved. Manual bookkeeping is documented only as a future proposal in FINANCE_PLAN.md.


## December 2026 interaction update

See [Live filters and profile editing](LIVE_FILTERS_AND_PROFILE_UX.md) for the current shared filter/navigation contract, full-page platform marketing editor, optional student interests and additive migration 000022. Existing authorization and publication boundaries remain unchanged.

## Explicit close versus save (2026-12-16)

Removed misleading Done footers from student/workspace/academic editors, bulk/import dialogs and attendance views. Save/confirm controls retain their existing actions; X remains the close control. Shared PreviewOverlay intercepts user dismissal of a form after input/change and requests explicit discard, while cancel keeps the in-memory draft and focus. Successful parent-driven closure is unchanged and one-time credential dismissal still clears secrets. Nested confirmation layers respect dialogDepth; nothing is persisted to browser storage.

Validation: TypeScript, ESLint, production build and changed-file Prettier checks passed. Browser regression suite: 23 passed initially; the two older scanner/exam close tests were updated to explicitly discard edited forms and both passed on rerun. Covers draft retention, X/outside/Escape dismissal, nested dialogs, credential clearing and Arabic/English light/dark responsive previews.
