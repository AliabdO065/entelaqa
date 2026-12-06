# Final architecture summary

Audited 2026-11-09. The authoritative current capability list is [STAGE_COMPLETION_MATRIX.md](STAGE_COMPLETION_MATRIX.md); milestone documents retain historical evidence. Appearance remains light/dark only, explicitly reconfirmed during the audit.

## Stack and application shape

Laravel 13.40.0, inertia-laravel 3.7.0, Vue 3.5.45, @inertiajs/vue3 3.11.0, TypeScript 5.9.3, Tailwind 4.3.5, Reka 2.11.0 and local shadcn-vue source components. Vite 7.3.7 builds route chunks and local fonts/licenses. PHP 8.4.27 and MySQL 8.4.13 were exercised locally. Lockfiles are the reproducible version authority; no dependency was added, removed or upgraded in this audit.

This is a modular Laravel monolith. Controllers compose scoped queries/DTOs and delegate transactional changes to focused actions. Form Requests validate mutations, Policies authorize resources, and the server owns routing. Vue uses Composition API, typed props, shared layouts and central Arabic/English dictionaries; no Vue Router, public API tier, state-store package or chart framework is needed. The official starter-kit provenance is preserved in README/FRONTEND_FOUNDATION.

## Tenancy, identities and routes

One MySQL database holds every tenant. Every educational/account `tenant_id` is non-null. Global administration, site settings, platform inquiries and platform activity have separate tables. The same mobile can represent independent users in different tenants. One teacher owner per tenant is enforced with a generated unique key; the same operator's admin and teaching accounts remain independent.

| Route | Boundary |
| --- | --- |
| `/` | Database-backed platform public content |
| `/{teacherSlug}` | Active, published public teacher allowlist |
| `/{teacherSlug}/login` | Tenant mobile/password session login |
| `/{teacherSlug}/dashboard` | Authorized owner summary; no student access |
| `/{teacherSlug}/{studentSlug}` | Authorized staff or the same student's private portal |
| `/{teacherSlug}/groups`, `/sessions`, `/exams`, `/grades`, `/tasks`, `/attendance`, `/contact`, `/settings` | Role-appropriate, tenant-scoped modules |
| `/admin` | Separate admin guard; platform KPIs/activity |
| `/admin/tenants/{adminTenant}/...` | Explicit admin tenant management; no impersonation |
| `/demo/*` | Fictional local/testing-only GET previews; always denied in production |

`IdentitySession` resolves tenant context before protected bindings, checks lifecycle/session versions and mandatory password change, and refuses cross-tenant access. `AppServiceProvider` scopes child IDs to tenant and parent records. Policies enforce ownership, active state and publication. Permanent tenant/student slug registries retain previous/archived identifiers; only safe GETs redirect, and private student redirects authorize first. Registration/recovery endpoints are absent.

Login normalizes Egypt-local and international mobiles, uses generic failures and scoped/IP throttles, regenerates sessions and keeps guards separate. Passwords are hashed and unretrievable. Newly generated temporary credentials exist only in a one-time no-store response and ephemeral component state; resets require operator reauthentication, revoke versions and force a change. Critical workspace operations refresh/re-authorize the actor after locking; student reset checks the current operator hash. Numeric mutation limits are scoped by guard/actor/tenant/route template; named login/public-form limiters retain their independent shared protections.

## Data relationships

- Tenant → users, profiles, tenant-local academic catalogs, groups, sessions, assessments, tasks, leads and activity. Platform admins are outside tenant accounts.
- Student user → one profile → many enrollments in groups. Membership departure preserves the row/history and future roster withdrawal markers.
- School year → terms; groups reference tenant-matched year/term/grade/subject/owner. Immutable weekly rules generate bounded UTC dated sessions with original timezone/occurrence keys and roster snapshots.
- Session/student roster tuple → at most one attendance row → revisioned actor-attributed corrections. Profile → many historical cards, at most one active opaque identifier.
- Assessment → immutable published questions/options, source groups and recipient snapshots → preserved attempts → answers. One final result per assessment/student selects the highest fully graded attempt, earliest tie. Marks use integer hundredths and DECIMAL(8,2). Short answers require manual review; release requires both result and assessment gates.
- Task → group sources and deduplicated assignment snapshots → self-reported progress and append-only transitions. Group changes do not erase assignments/history. Legacy text-submission tables are preserved; they do not imply a separate active submission/review workflow in the approved current task scope.
- Tenant and platform leads remain separate; private staff notes are encrypted. A global `site_settings` singleton holds deliberately public platform content. Existing private owner contacts never become public defaults.

Composite tenant/parent/type/actor FKs, permanent uniqueness, generated active-record keys and CHECK constraints reinforce application rules. Parent deletions restrict historical destruction. Migrations are additive upgrades; published history and populated downgrade guards are intentional. Migration 000012 adds the cross-workspace activity ordering index without new tables or modifying learner rows.

## Modules, privacy and storage

Staff summaries use actual counts, a defined last-30-day attendance denominator, five chronological upcoming lessons, five recent marks and eight redacted activity items. Student summaries are separately built from only own released/assigned/rostered data, with a weighted valid-grade average and bounded queries. Admin global activity merges eight indexed rows per source before its final limit. Exam publication inserts missing recipients in bounded batches instead of checking each student separately.

Private pages use no-store/noindex, encrypted Inertia history and disabled DevTools recording. Vue escapes plain content; no arbitrary HTML editor is introduced. Query exception reporting logs SQLSTATE and a query fingerprint, never bindings/driver text. Security middleware supplies frame/content-type/referrer/permissions headers and production CSP; HTTPS production responses receive HSTS. Generic local-disk serving is disabled.

All files use the local private disk and generated tenant/student paths. Policies guard student photos and print/export routes; deliberate public marketing images have controlled public delivery. Image type, byte and dimension limits reject SVG. CSV imports are bounded/stateless and credentials are not stored in inventories; exports neutralize formula-leading names. QR encoding/decoding is local, with lazy camera workers. Static QR possession is neither authentication nor proof of physical presence.

## Operation and extension points

Use one PHP host, MySQL, private filesystem and per-minute Laravel Scheduler. Synchronous bounded workflows need no queue service. Existing dates remain UTC; tenant timezone defaults Africa/Cairo. Build assets off-host; Node/Redis/SSR are not serving requirements.

Future assistant roles, subscriptions, attachments, chat, hosted video, custom domains, cross-tenant account linking and high-concurrency lock changes require new approved boundaries. No speculative RBAC/CMS/repository layer was added. See DEPLOYMENT, BACKUP_AND_RECOVERY and PRODUCTION_CHECKLIST for the operator gates; local software verification is distinct from production deployment validation.
