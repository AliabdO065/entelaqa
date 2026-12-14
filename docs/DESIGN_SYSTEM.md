# Design system

Date presentation uses readable localized Gregorian month names and the shared DateField/calendar styling described in [DATE_PRESENTATION.md](DATE_PRESENTATION.md). Display changes must not alter scheduling conversion or server deadlines.

Unified owner editor/academic navigation: [UNIFIED_PROFILE_AND_ACADEMIC_NAV.md](UNIFIED_PROFILE_AND_ACADEMIC_NAV.md) consolidates public content/contact/branding in the portfolio page and groups teacher academic links in a keyboard/mobile/RTL-aware expandable section. Academic headers/tiles/group cards use existing tokens and real authorized totals, including compact 320px layouts.

Portfolio/task UX (2026-12-03): [PORTFOLIO_AND_PROGRESS_UX.md](PORTFOLIO_AND_PROGRESS_UX.md) defines the full-page portfolio editor exception, public owner team cards, refined responsive canvas and shared one-step task progress buttons/checks. Existing tokens, RTL/LTR, light/dark and reduced-motion behavior remain.

Directory polish, 2026-12-03: shared data-table/data-list/data-row styles provide restrained headers, separators, compact spacing, hover and keyboard focus states. Real student rows separate identity, group/grade, account status and actions; selected rows remain visible. Native shared/demo, teacher and import tables use the same table styling; academic and attendance lists reuse the row surface. Shared button outlines are lighter and radii consistent. ActionButton supplies 44px icon-only row operations with translated accessible names and native tooltips. Add remains a discoverable text button; visible Add/Edit labels omit redundant entity names. Confirmation, save, publish and submit controls retain text. Archive remains confirmed/reversible, never permanent deletion. See MANAGEMENT_DIALOGS; the subsequently implemented finance extension uses the same controls and responsive monetary cards (FINANCE.md).

Phone fields now share a separate native country selector and national-number input through `PhoneInput`/`FormField`, defaulting to Egypt. Tenant login offers translated mobile/username mode buttons; admin keeps mobile entry. Preserve keyboard focus, LTR digits inside RTL pages, 44px controls, empty optional numbers and narrow-viewport form visibility. See [PHONE_AND_USERNAME_LOGIN.md](PHONE_AND_USERNAME_LOGIN.md).

Final audit update (2026-11-09): [STAGE_COMPLETION_MATRIX.md](STAGE_COMPLETION_MATRIX.md) and [FINAL_ARCHITECTURE_SUMMARY.md](FINAL_ARCHITECTURE_SUMMARY.md) are the current implementation inventory. Older milestone/future-tense statements below are historical and do not override the delivered domain contracts. Deployment and remaining environment gates are in [DEPLOYMENT.md](DEPLOYMENT.md) and [OUTSTANDING_ISSUES.md](OUTSTANDING_ISSUES.md).

Public marketing and contact are now connected to the database. [PUBLIC_CONTACT_AND_SETTINGS.md](PUBLIC_CONTACT_AND_SETTINGS.md) is the current contract for public submissions, anti-spam, separate platform/tenant inboxes, encrypted staff notes, editable bilingual site/teacher branding, controlled photos and SEO. It supersedes historical mock-contact/config-only content notes below. Public signup remains disabled.

The real student dashboard uses personal identity, compact mobile KPI cards, released-grade bars, current work, lessons, attendance and an actual private QR card. `LearningSection`, `ProgressBar`, `TaskBadge`, `TaskProgressControl`, `TaskShell` and `StudentTargetPicker` provide reusable, translated views with skeleton/empty/error states. Charts use native HTML/CSS and accessible numeric labels. See [STUDENT_PORTAL_AND_TASKS.md](STUDENT_PORTAL_AND_TASKS.md).

Real assessments now reuse dashboard/student layouts and existing fields, dialogs, buttons and pagination through `AssessmentShell`, `ExamQuestion` and `ExamStatus`. Bilingual builders support ordering/preview; student attempts show a server-derived timer, explicit final confirmation and visible save/conflict states without persistent answer drafts. [ASSESSMENTS.md](ASSESSMENTS.md) records the implemented multiple-attempt/best-score behavior, replacing the original one-attempt UI proposal below.

Real QR cards and attendance use the approved dashboard/student layouts, responsive roster cards, existing review/confirmation dialogs, four translated attendance statuses and lightweight lazy camera controls. Private print styles preserve names, readable QR quiet zones and notices while hiding navigation/actions. Camera-denied/unsupported/HTTPS states always provide manual alternatives. See [QR_ATTENDANCE.md](QR_ATTENDANCE.md).

Academic catalogs, groups, enrollment and calendar/list views now use the approved real dashboard/student layouts. `AcademicEditor`, `AcademicCalendar` and `AcademicLessons` provide shared translated, responsive forms, weekly labels and session timelines without a calendar dependency. See [ACADEMIC_ORGANIZATION.md](ACADEMIC_ORGANIZATION.md).

Real teacher-management screens now reuse DashboardLayout, AppSidebar, Header, MobileNav, TeacherDialog and the existing form/confirmation/stat components with a typed management context. Navigation, workspace labels and counts come from backend data; demo-only links/identity text stay confined to preview pages. See `WORKSPACE_MANAGEMENT.md` for the implemented profile, credential and directory flows.

## Visual direction

Premium through readable typography, balanced space, restrained color and reliable interaction. The frontend implementation follows the user's updated direction: navy `#0C1427`, indigo `#655CF6` and emerald `#10B981`, with refined neutral surfaces. Prefer text and small SVG icons over imagery, gradients and decorative motion. Public pages and private Vue screens share CSS variables and semantic tokens in `resources/css/app.css`.

| Token | Initial direction |
| --- | --- |
| Background / foreground | Light `#F7F8FC` / `#0C1427`; dark `#0C1427` / `#EDF0FA` |
| Surface / muted surface | Light `#FFFFFF` / `#F0F2F8`; dark `#141F35` / `#1B2942` |
| Primary / on-primary | Indigo `#655CF6` / `#FFFFFF`; light text links use darker `#5146CD`, dark text links `#BAB5FF` |
| Border / focus | Light `#E5E8F1` / `#655CF6`; dark `#29364E` / `#AAA4FF`; inputs use stronger separate borders |
| Status | Separate success, warning, danger, info tokens; always pair with text/icon and verify contrast |
| Spacing | 4px base; 8/12/16/24/32/48px common steps |
| Radius | 10px buttons, 18px inputs, 24px panels/dialogs; consistent rather than pill-shaped everywhere |
| Elevation | Border first; subtle shadow for overlays and raised surfaces only |

These are proposed starting values, not a certified contrast palette. Verify every foreground/background/state combination before release. Implement semantic Tailwind/shadcn variables so a component never selects a fixed light-only color.

## Typography and bilingual behavior

- Arabic default: locally hosted Cairo Variable, with Inter Variable for English. Bundle only Arabic/Latin WOFF2 subsets, respect their SIL Open Font Licenses and provide system fallbacks with `font-display: swap`. Do not load a font service on student pages.
- Body 16px minimum, Arabic line height approximately 1.7, Latin 1.5; supporting text 14px, headings 20/24/32/40px according to screen. Avoid uppercase transformations and letter spacing on Arabic.
- Set `html lang` and `dir` on the server before rendering. Update both on locale change; synchronize Vue direction provider and teleported dropdown/dialog content. See [shadcn-vue RTL guidance](https://shadcn-vue.com/docs/rtl).
- Use logical inline/block properties, `start/end` positioning and directional icons only where meaning requires mirroring. Never mirror QR images, logos, checkmarks or playback symbols automatically.
- Phone inputs/URLs and code are LTR within an RTL interface using directional isolation. Normalize Arabic/Persian input digits on the server. Display dates/numbers through locale-aware formatters; grade entry accepts a validated canonical decimal representation.
- Keep UI dictionaries separate from tenant-authored bilingual content. Arabic content is required where the domain requires a title/name; English content is optional. Omitted or blank English uses the authored Arabic before server validation, including nested content. Preserve non-empty English, all length/type checks and explicit publication gates.
- Resolve authenticated preference, then guest preference cookie, then tenant/platform default. A locale change must preserve current authorized navigation and unsent form data where feasible. Translate validation, accessibility labels, emails if later added, and server errors.

## Appearance and layout

Appearance uses one shared icon button that toggles light/dark immediately on every page. Default to light for first visits and unsupported legacy preferences. Persist the explicit choice in the appearance cookie and apply it before paint with the bootstrap script. Do not follow device appearance or show a theme menu. Persist only non-sensitive preferences locally. No student records or answers in localStorage/service-worker caches.

The frontend implements MarketingLayout, DashboardLayout, PublicAuthLayout and StudentLayout with shared primitives. DashboardLayout has a clearly labelled platform-admin variant for fictional previews, reusing navigation and header components. Real authenticated admin identity remains a backend milestone. Always show workspace name and current role; admin chrome must make its broader authority clear. The owner dashboard opens with today's sessions and pending work. Student profile opens with next session, assigned work and released progress, without peer comparisons. See [WORKSPACE_PREVIEWS.md](WORKSPACE_PREVIEWS.md) for the current component and demo-interaction contracts.

Mobile baseline is 360px, verified down to 320px, with no page-level horizontal overflow. Public content max width about 1120px; private screens about 1280px. At desktop, use a 240px collapsible sidebar; on mobile use a labeled drawer and compact header. A few primary student destinations can use a bottom navigation only if it leaves room for safe-area insets and browser keyboard. Keep confirmation actions visible and avoid hover-only controls.

Tables use server pagination, explicit filters and meaningful mobile card alternatives. Dense grade-entry grids may have labeled contained horizontal scrolling, with the student column understandable at all widths. Display skeletons sparingly; every screen needs empty, loading, error, forbidden and archived states. Distinguish zero score, unreleased result and missing value.

## Components and interaction contracts

Management create/edit forms use centered dialogs, including students, teachers, academic organization, tasks, assessments and branding settings. Keep tables, calendars and detail pages in their existing layouts. Use viewport margins, an internally scrolling body, logical RTL/LTR positioning and explicit close controls. Route-backed editors return to their module/record when closed; nested exam previews layer above their editor and restore focus to their invoker. See [MANAGEMENT_DIALOGS.md](MANAGEMENT_DIALOGS.md). Authentication, public contact and exam-taking retain their dedicated flows.

Use selected shadcn-vue primitives: Button, Input, Label, Textarea, Select, Checkbox, RadioGroup, Dialog/AlertDialog, Sheet, Dropdown, Tabs, Table, Badge and Toast as needed. Keep domain components in separate folders: StudentSummary, GradeValue, AttendanceStatus, SessionRoster, ExamTimer, TaskStatus and QrProfileCard. Do not install every registry component or an entire chart library for a simple summary.

- Forms have persistent labels, field-level errors and a focusable error summary. Keep user input after validation failure; disable duplicate submission while pending and provide a visible success result.
- Password generation/reset uses a warning dialog and recent-password confirmation when required. The returned temporary secret appears in a dedicated one-time view with an explicit copy action, no toast/log/URL persistence and no retrievable history. Fetch the non-cacheable JSON response into ephemeral component state, never Inertia props/history or a flash message; clear it on dismissal/navigation. Explain that generating a replacement invalidates the previous password.
- CSV import uses upload -> validation preview -> confirm -> per-row results. Show target workspace prominently. Never silently overwrite student accounts.
- QR attendance shows student identity, chosen dated session, roster eligibility and existing status before a separate confirm button. Include a manual lookup fallback; camera permission is optional.
- Exams show availability, duration, one-attempt rule, autosave status and a server-derived timer. Warn on unsaved changes; use save revisions and recover saved answers after reconnect. Require explicit final submission. Timeout behavior must be explained and enforced server-side.
- Grades/results clearly label release status and maximum points. Attendance status includes a text label; correction dialogs ask for a reason when appropriate.
- Archive dialogs explain historical preservation and access changes. Do not label an archive action as permanent deletion.

## Accessibility and performance acceptance

Target WCAG 2.2 AA: normal-text contrast at least 4.5:1, large text/UI indicators at least 3:1 where applicable, keyboard access, visible focus, semantic headings, descriptive labels and correct dialog focus management. Use 44px touch targets where practical. Respect reduced motion, 200% zoom and text scaling; no essential information conveyed by animation/color alone. Announce save failures/accessibility errors without announcing the exam timer every second.

Proposed engineering budgets, to measure on representative pages: public initial compressed JS <= 100KB, authenticated initial route JS <= 250KB excluding optional lazy QR/camera code, compressed CSS <= 60KB, total font transfer <= 200KB, and paginated Inertia props <= 100KB. The user explicitly chose Vue/Inertia for public pages; track its runtime/dictionary cost and investigate a budget overrun rather than removing necessary accessibility/security. No claimed Lighthouse/Core Web Vitals scores until measured; target LCP <= 2.5s, INP <= 200ms and CLS <= 0.1 under a documented mobile test profile.

Release matrix: Arabic/English x light/dark x mobile/desktop, plus keyboard navigation, reduced motion, empty states, long Arabic text, mixed-direction phone/slug, validation errors, slow/offline saves and a real QR scan. Check portal placement, directional animations and table reading order manually in addition to automated checks.


## December 2026 interaction update

See [Live filters and profile editing](LIVE_FILTERS_AND_PROFILE_UX.md) for the current shared filter/navigation contract, full-page platform marketing editor, optional student interests and additive migration 000022. Existing authorization and publication boundaries remain unchanged.


## Workspace-first branding

See [Workspace branding](WORKSPACE_BRANDING.md): tenant areas use their own published identity/profile link and a discreet platform footer credit. Public/private image and publication gates remain unchanged.

Account menus, compact search-first filters, server-side sorting and optional English are documented in [ACCOUNT_AND_DIRECTORY_UX.md](ACCOUNT_AND_DIRECTORY_UX.md).
