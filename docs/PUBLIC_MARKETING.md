# Public marketing and login presentation

Final audit update (2026-11-09): [STAGE_COMPLETION_MATRIX.md](STAGE_COMPLETION_MATRIX.md) and [FINAL_ARCHITECTURE_SUMMARY.md](FINAL_ARCHITECTURE_SUMMARY.md) are the current implementation inventory. Older milestone/future-tense statements below are historical and do not override the delivered domain contracts. Deployment and remaining environment gates are in [DEPLOYMENT.md](DEPLOYMENT.md) and [OUTSTANDING_ISSUES.md](OUTSTANDING_ISSUES.md).

Public marketing and contact are now connected to the database. [PUBLIC_CONTACT_AND_SETTINGS.md](PUBLIC_CONTACT_AND_SETTINGS.md) is the current contract for public submissions, anti-spam, separate platform/tenant inboxes, encrypted staff notes, editable bilingual site/teacher branding, controlled photos and SEO. It supersedes historical mock-contact/config-only content notes below. Public signup remains disabled.

Current authentication update: [AUTHENTICATION.md](AUTHENTICATION.md) supersedes this milestone's mock-login notes. The original login design now submits to Laravel; tenant availability and login branding come from active database tenants. Contact forms remain mock UI, and public marketing content still comes from configuration.

This task extends the existing Vue/Inertia design system, preserving the dashboard/student demos. No packages were added. There is no contact API, credential verification, registration, payment interface or database change.

## Pages and composition

- `/`: platform home with a brand-led hero and a small product illustration, assessment/progress/attendance/privacy benefits, featured teacher introduction, learning journey, FAQ, inquiry UI and a full footer.
- `/{teacherSlug}`: public teacher template with bilingual headline/introduction, portrait placeholder, teaching background, subjects/levels, course/review outlines, learning journey, benefits, FAQ and a teacher-context inquiry UI. The first configured example is `/physics-studio`.
- `/{teacherSlug}/login`: responsive sign-in presentation with workspace branding, mobile/password fields, password visibility control, workspace-scope explanation and help/back links. Its sample path is `/physics-studio/login`.

`MarketingLayout` supplies responsive public navigation, language/theme controls, an accessible Reka mobile drawer and footer. `PublicAuthLayout` gives login its own focused composition, with a lightweight CSS/SVG illustration on desktop. Shared sections live in `resources/js/components/marketing`: LearningPreview, PublicPortrait, TeacherIntroduction, CourseGrid, HowItWorks, LearningBenefits, FaqSection, ContactSection/InquiryForm, MockResponseControl and FormStatePanel. FAQ uses native keyboard-accessible details/summary elements; no accordion dependency is needed.

All surfaces reuse Cairo/Inter, navy/indigo/emerald tokens, logical spacing, numeric isolation, focus styles, reduced-motion behavior and the existing shadcn-vue Button. Public form copy is in `resources/js/i18n/public.ts`, merged into the central typed dictionary. Locale switching preserves the current draft and re-translates validation messages.

## Configurable teacher content

`config/marketing.php` holds `featured_teacher` and a keyed `teachers` collection. A profile supplies `slug`, `active`, `published`, `isTemplate`, bilingual `displayName`, `headline`, `introduction`, `biography`, optional `experience`, subjects/levels and course-outline cards. `PublicTeacher` in `resources/js/types/marketing.ts` is the frontend contract. Course outlines are presentation content, not course management, enrollment or checkout entities.

The initial profile uses a generic “Physics Studio” identity, a portrait placeholder and null experience. It makes no claim about a real person, years taught, qualifications, student counts or testimonials. Supply verified content later, and turn off the template marker only when that content is ready. A real portrait requires a future approved asset/storage path; none is downloaded or uploaded in this task.

`FrontendController` currently resolves this configuration and serializes allowlisted fields. Nested course cards are allowlisted too. Replace that provider with a published tenant public-content DTO later; do not serialize an account/model directly. Login receives only `PublicTeacherIdentity`: slug, bilingual display name and whether a public page exists. It does not receive unpublished biography/course drafts or account information.

`ReservedSlugs` centralizes system names and canonical slug checks. Explicit system routes precede public routes; reserved names are excluded by the route constraint and rechecked by the resolver. Unknown/inactive workspaces return 404. Public profile rendering additionally requires publication. An active unpublished workspace can render its branding-only login UI, with safe fallback links to the platform instead of a nonexistent public page. This is presentation lookup, not tenant authentication or private-record authorization.

## Mock form contract

The inquiry form requires name (2–120 characters), international mobile, inquiry type (student/teacher/parent/other) and message (10–2,000 characters). Email is optional, validated when supplied. Mobile preview validation accepts Arabic/Persian/English digits and common formatting, requiring an explicit country code. Native email/tel input directions remain LTR inside Arabic layouts.

Both forms visibly state that they are interface previews and require sample details. Preview-response selection is inside a collapsed “Form preview tools · reviewers only” disclosure, below the primary action. It is optional development tooling, not a user field or required step. Opening it lets reviewers choose success or error. Valid submission disables controls, displays a loading state for one second, then displays the selected local response. No fetch, Inertia submission or POST occurs. Browser tests observe network requests and check that values do not enter history/localStorage/sessionStorage.

Contact links target the form card itself (`#contact`), below the sticky header; the longer introduction is desktop-only. A single root scroll offset prevents the former double anchor spacing. The mobile menu explicitly scrolls again when the same contact hash is selected after scrolling away. Direct/cross-page contact links and keyboard focus follow the same destination. Long inquiry forms scroll with the document; there is no fixed-height or nested scrolling form container.

The sign-in layout prioritizes the fields and primary action on mobile: compact header/back/workspace branding, shorter preview notice, reduced vertical spacing, and workspace-scope copy after the action. Field text remains 16px on mobile. Appearance now uses the same shared one-click light/dark toggle on every page, with a translated label describing the next action. First visits default to light, saved explicit choices persist, and unsupported old preferences fall back to light. Device-following mode, its menu, copy and media-query listener have been removed at the user's request.

Inquiry errors retain the draft; success explicitly says nothing was sent and offers a fresh form. Invalid input focuses an error summary with links to the fields. Login errors remain generic, preserve the mobile number and clear the password; success also clears it and explicitly says no sign-in occurred. Timers are cleaned up on unmount, and passwords are cleared on unmount. Locale/theme preferences are the only persisted client preferences.

Future backend work must independently normalize/validate input, resolve tenant context, enforce authorization where required, implement CSRF/rate limits and spam controls, define retention and audit/redaction rules, and replace the mock controls/notices. Inquiry type never grants an account role or access to student data. Do not connect these forms to a new API without an explicitly authorized backend task.

## Verification and remaining launch work

Focused Laravel tests cover publication/lifecycle rules, configurable content, reserved/unknown/malformed slugs, public-field allowlists, branding-only login payloads and absent POST APIs. Browser checks cover inquiry/sign-in state transitions without network writes, draft preservation across locales, password clearing, native FAQ keyboard behavior and mobile drawer focus/navigation. The public viewport matrix covers 320, 390, 640, 768, 1024, 1280 and 1440px across Arabic/English and light/dark.

Local screenshots are ignored under `.tools/qa/public-*`. Capture routines reset scroll before full-page/hero shots so sticky navigation does not appear at an artificial position inside a tall element capture. The project README contains the PHP 8.4 startup and check commands.

Vue/Inertia public rendering is now the user's explicit direction and supersedes the earlier Blade marketing proposal. There is no persistent SSR process. Before launch, resolve initial metadata/indexing strategy, measure Core Web Vitals on target hosting, address the public JavaScript budget, supply verified teacher content and implement the separately authorized backend. The public UI alone does not establish tenant security or authentication.

Verified on 2026-11-07: formatting, zero-warning ESLint, TypeScript, Laravel Pint and the production build pass. All 11 PHP tests pass (240 assertions), and all 12 browser tests pass, including the existing foundation regressions. Desktop/mobile English-light and Arabic-dark screenshots and inquiry success/error panels were visually inspected. No dependencies were added or updated.

Measured initial compressed JavaScript, including entry/static imports/page: platform 134.6 KiB, teacher page 134.4 KiB, login 125.8 KiB. Shared CSS is approximately 9.7 KiB gzip; the existing font subsets remain approximately 113 kB total. The public pages exceed the proposed 100KB JavaScript budget; public runtime/dictionary loading remains a measured optimization follow-up. No giant background images or external image/font services are used.

Mobile form/appearance follow-up verification on 2026-11-07: formatting, ESLint, TypeScript, Pint and production build pass; Laravel passes 14 tests/402 assertions. The complete 25-case browser suite passes, including all public/staff/student viewport matrices. New regressions measure the actual contact-card position below the sticky navigation, repeated contact selection and navigation from login, access to the inquiry submit action, and initial login-action visibility on common phone/tablet/desktop heights. Small 320×640 screens retain normal document scrolling. A focused rerun additionally verifies explanatory appearance labels, popup bounds and Escape focus restoration in Arabic/English. Login, contact start/end, appearance menu and existing workspace screenshots were visually reviewed. No dependencies or backend behavior changed.

Subsequent approved appearance simplification: the automatic/device option and dropdown were removed throughout the UI, TypeScript preference type, translation dictionary, first-paint bootstrap and preference initialization. Only light/dark remain, with a shared native icon button, light default and remembered selection. Unsupported legacy cookie values normalize to light. No appearance media-query listeners remain. The full 26-case browser suite passes, including keyboard toggling, reload/navigation persistence, independence from device appearance, pre-Vue bootstrap behavior and legacy-cookie normalization. Formatting, lint, TypeScript, production build, Pint and 14 Laravel tests/402 assertions also pass. The permanent project/design/product/database/route documents reflect the two supported choices.
