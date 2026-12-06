# Workspace frontend previews

Interaction update: management create/edit surfaces are centered popups, including the demo exam builder. `StudentDrawer.vue` retains its filename but no longer renders a side drawer. See [MANAGEMENT_DIALOGS.md](MANAGEMENT_DIALOGS.md) for shared scrolling, nested focus and real-versus-demo behavior.

Final audit update (2026-11-09): [STAGE_COMPLETION_MATRIX.md](STAGE_COMPLETION_MATRIX.md) and [FINAL_ARCHITECTURE_SUMMARY.md](FINAL_ARCHITECTURE_SUMMARY.md) are the current implementation inventory. Older milestone/future-tense statements below are historical and do not override the delivered domain contracts. Deployment and remaining environment gates are in [DEPLOYMENT.md](DEPLOYMENT.md) and [OUTSTANDING_ISSUES.md](OUTSTANDING_ISSUES.md).

Scope: visually complete, fictional frontend demonstrations. These extend the existing Vue/Inertia foundation without adding authentication, accounts, database schemas, mutation APIs or browser record persistence. The product, architecture, database and permission documents remain the contracts for the future backend.

Subsequent schema milestone: [SCHEMA_IMPLEMENTATION.md](SCHEMA_IMPLEMENTATION.md) adds migrations/models/factories independently. This preview UI remains fixture-backed; its sample view models and local-only interactions were preserved. Short-answer storage and multi-group enrollments now exist in the schema, but their real DTO/UI and business workflows remain future tasks.

## Review routes

| Route | Preview |
| --- | --- |
| `/demo/admin` | Platform KPIs, quick actions, teachers and activity |
| `/demo/admin/teachers` | Searchable teacher/workspace directory and add-teacher dialog |
| `/demo/admin/students` | Cross-workspace student directory, combined search/group/status/workspace filters, centered add/edit dialog and reset preview |
| `/demo/admin/activity` | Filterable fictional activity timeline |
| `/demo/dashboard` | Teacher KPIs, upcoming lessons, attendance chart, recent grades and student directory |
| `/demo/dashboard/{section}` | `students`, `groups`, `schedule`, `exams`, `grades`, `attendance`, `tasks` |
| `/demo/dashboard/students/01` | Staff student profile; fixture IDs `01`–`08` |
| `/demo/admin/students/12` | Admin student profile; fixture IDs `01`–`12` |
| `/demo/student` | Personalized learning dashboard, released grades, exams, classes, checklist, attendance and ID |
| `/demo/student/profile` | Current sample student's profile and ID (`01`) |
| `/demo/exams/builder` | Bilingual objective-question draft builder |
| `/demo/exams/take` | Intro, question navigation, answers, review flags and explicit finish confirmation |
| `/demo/states/{state?}` | `ready`, `empty`, `loading`, `error`, `forbidden` visual designs |

Every route requires local/testing environment **and** `frontend.demo_enabled`. Production returns 404 even if the flag is true. All demo responses are private/non-cacheable and carry noindex headers. No preview is mounted at real `/admin` or protected tenant profile/dashboard URLs. GET requests never mutate records; these paths have no POST handlers.

## Component and data contracts

- The established DashboardLayout, AppSidebar, Header and MobileNav accept an admin variant that clearly identifies platform scope. StudentLayout keeps its distinct top navigation, quieter learning surfaces and focused exam page. Both retain the original fonts, colors, tokens, appearance controls and RTL conventions.
- `resources/js/types/workspace.ts` defines students, teachers, groups, lessons, grades, attendance, tasks, activity, objective exams and per-student exam results. Results are separate from exam definitions and match student identity/release status before display. `resources/js/data/workspace.ts` is the single source for fictional workspace fixtures. The original component-library fixtures remain illustrative; they are not production adapters.
- `useWorkspaceData` formats bilingual display rows, percentages and dates in `Africa/Cairo`. UI translations live in `i18n/workspace.ts`, merged into the central typed dictionary. Language changes update both text and direction, including portal overlays.
- DataTable supports combined filters, normalized search, pagination, named cell slots, desktop tables and mobile cards. These operations run over small in-memory arrays; production must replace them with authorized server queries/pagination.
- Shared domain components live under `components/workspace`: directories, overlays, credential reset, lesson list, groups/schedule, exams, grade and attendance history, student ID, tasks, activity, state selection/boundary and a demo banner. Profile and dashboard pages compose these components instead of duplicating the educational records UI.

## Interaction boundaries

| Interaction | Actual preview behavior |
| --- | --- |
| Add/edit student or teacher | Validate local input and show a review design. No account/record is created, directory changes or count changes. Closing discards the draft. |
| Password reset | Explicit confirmation generates a random **non-working** `DEMO-` sample in a component ref. Existing passwords are never shown. Dismissal/navigation clears it; reopening requires confirmation again. Copy is an explicit user action. No secret is returned in Inertia props, history, URLs, logs or storage. |
| Grade editing/release | Bounds validation and confirmation/result design; original score and release state remain unchanged. |
| Tasks | Open instructions and review a local text draft. Student checkboxes are visit-only reminders, not task submissions/completions. No response or feedback is transmitted. |
| Exam builder | Edit bilingual prompts/options, objective question type, points and a draft answer selection; add/remove questions and review. No save, publication, assignment or grade calculation. |
| Exam attempt | Student questions have no answer-key field. Selections/flags exist only in component state. Timer is explicitly illustrative and does not run. Finishing clears selections without submission or score. |
| Student ID / QR | Decorative SVG labelled **not scannable**, with no encoded identifier/URL. It does not authenticate or prove access. Real protected QR navigation remains future work. |
| Attendance scanner | No camera permission, image decoding or QR library. Simulated selection/manual `ST-0001` lookup searches fixtures. The chosen session's group must match; explicit identity/session review enables a confirmation design. Roster records remain unmarked. |
| Empty/loading/error/forbidden | User-selectable designs; no real fetch, failed request or permission decision. Retry uses a short local delay. |

Names and educational records are fictional and labelled as such. Full fixture modules are browser assets; **never substitute real learner data into them**. Demo role navigation and fixture allowlists are presentation constraints, not tenant isolation or authorization. Student views filter visible released/own fixture records; future private responses must be allowlisted and scoped server-side, with Laravel Policies and separate admin/tenant identities.

No new dependencies were needed. The UI reuses Vue, Inertia, Tailwind, the local shadcn Button, Reka dialogs and Lucide icons. No camera/QR/chart/state-management package or external font/image service was added.

## Changed-file guide

| Files | Purpose |
| --- | --- |
| `pages/Admin.vue`, `StudentProfile.vue`, `ExamBuilder.vue`, `ExamTaking.vue`, `States.vue` | New Inertia preview pages |
| `pages/Dashboard.vue`, `Student.vue`, `components/WorkspaceSection.vue` | Extend existing teacher/student surfaces using shared domain components |
| `components/workspace/{StudentDirectory,StudentDrawer,TeacherDialog,CredentialReset,PreviewOverlay}.vue` | Local account-management demonstrations and accessible overlays |
| `components/workspace/{GradeHistory,AttendanceHistory,AttendanceWorkspace,LessonList,GroupsSchedule,ExamList,TaskList,StudentProfileContent,StudentIdCard,ActivityTimeline}.vue` | Reusable educational record/workflow views |
| `components/workspace/{DemoBanner,WorkspaceStatus,StateBoundary,StateSelect}.vue` | Scope notices, translated statuses and state designs |
| `components/{DataTable,StudentTable,FormField,AppSidebar,Header,MobileNav}.vue` | Combined filters, management cells, bilingual input direction and admin chrome |
| `layouts/{DashboardLayout,StudentLayout}.vue`, `composables/useNavigation.ts` | Clearly distinct role navigation and responsive shells |
| `types/workspace.ts`, `types/index.ts`, `data/workspace.ts`, `composables/{useWorkspaceData,useDemoData}.ts` | Typed fixture view models and display adapters |
| `i18n/{workspace,dictionary}.ts` | Central Arabic/English UI copy with key parity |
| `app/Http/Controllers/FrontendController.php`, `routes/web.php` | Read-only, gated, allowlisted preview routes |
| `tests/Feature/WorkspacePreviewTest.php`, `tests/frontend/workspace.spec.ts` | HTTP boundary and browser interaction/responsive verification |
| `AGENTS.md`, `README.md`, related `docs/` files | Permanent demo boundaries, review routes and implementation status |

Frontend paths above are relative to `resources/js/`. Existing semantic CSS tokens, dependency manifests/locks, public marketing components and authentication/database boundaries were preserved.

## Verification and remaining production work

Run the documented format, lint, TypeScript, Vite, Pint, Laravel and Playwright commands from README. `WorkspacePreviewTest` covers each new route's environment gate, read-only methods, non-cacheable headers, fixture allowlists and absent answer/credential props. `workspace.spec.ts` exercises dialogs, validation, fixture immutability, one-time sample dismissal, roster checks, manual lookup, local drafts, exam navigation/finish and state recovery. It also checks all new routes at 320/768/1024/1440px in Arabic/English and light/dark, with representative 390px screenshots. Existing tests verify manual appearance switching, preference persistence, focus trapping and previous public pages.

Verification completed on 2026-11-07:

- Prettier formatting/check, ESLint with zero warnings, Vue TypeScript, production Vite build and Laravel Pint pass.
- Laravel: 14 tests, 402 assertions pass without a database.
- Browser coverage: a fresh complete Playwright run during the follow-up requirements audit passed all 23 cases together (6.8 minutes). This includes bilingual field direction, provisioning/reset dialogs, exam previews, public inquiry/login compatibility, responsive matrices and refreshed screenshots.
- The new workspace matrix checks 320/768/1024/1440px, Arabic/English and light/dark, with no page overflow or uncaught browser errors. Additional dialog checks cover 320/390/1440px, RTL/LTR portal direction, focus trapping/restoration and validation focus. Existing tests cover manual appearance persistence independently of OS changes.
- Desktop/mobile English-light and Arabic-dark screenshots of admin, student profile, teacher dashboard, exam builder/question screen and scanner were visually reviewed. Artifacts remain local and ignored under `.tools/qa/`.

These checks do not establish real security, QR decoding, autosave, camera compatibility, exam timing/grading or backend behavior. Implement the identity/tenant-policy milestone before collecting learner data. Future work must also support many-to-many group membership, session roster snapshots, per-student exam attempts, authoritative attendance status and result-release rules. The small preview model intentionally uses a single primary group per student.

Retain the known public JavaScript budget concern from FRONTEND_FOUNDATION.md: the bilingual Vue/Inertia runtime already exceeds the proposed 100 KiB public initial budget. This stage adds UI dictionary text but no dependencies. Review route/dictionary splitting and deployed performance before launch; no Lighthouse/Core Web Vitals claim is made here.
