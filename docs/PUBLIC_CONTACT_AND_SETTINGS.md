# Connected public marketing and inquiries

This milestone replaces the historical mock contact form and config-only platform marketing content. Existing Laravel/Vue layouts remain in place. No registration, CMS package, mail queue or new dependency was introduced. Teacher public profiles still use the workspace management contracts in [WORKSPACE_MANAGEMENT.md](WORKSPACE_MANAGEMENT.md).

## Public submission

`POST /contact` addresses the platform owner. `POST /{teacherSlug}/contact` addresses only that active, published, canonical tenant. Route resolution chooses the destination; submitted tenant IDs, roles, lead status and private notes are prohibited. Alias POSTs are rejected rather than replayed. Publication and tenant status are checked again under the tenant lock when saving.

Required fields: name (2–120 characters), mobile, inquiry type (`student`, `teacher`, `parent`, `other`) and message (10–2,000 characters). Email is optional, at most 254 characters. `PhoneNumber` normalizes Arabic/Persian digits, Egypt-local mobiles and international E.164 syntax; this does not verify ownership. Validation and all interface text support Arabic and English.

Every submission uses session CSRF protection, a hidden `website` honeypot, and an encrypted recipient-bound form token issued by the public page. Tokens require two seconds of fill time and expire after two hours. Expired pages ask the visitor to refresh. Honeypot submissions receive a generic accepted response without saving or sending mail. A shared limiter permits 5 submissions/minute and 30/hour per hashed IP across all public destinations, including invalid submissions. These are bounded anti-spam measures, not a guarantee against human spam; tune limits for shared-network traffic if necessary.

The existing inquiry component now submits real JSON and renders server validation, loading, success, throttling and retry states. It stores no drafts in browser history, localStorage or sessionStorage, clears personal fields after success/unmount, and aborts requests when leaving. Public responses reveal no lead IDs. No account is created. Contact preview outcome controls have been removed from real public forms; `/demo/*` fixtures remain distinct.

## Contact navigation and responsive form

The contact anchor stays on the inquiry card, below the sticky marketing header. The initial form uses full-width name/phone rows on narrow screens, compact email/type columns, a shared phone hint linked to its input, a shorter resizable message area, and 44px minimum input targets. The shared country selector is separate from the national phone number; wider layouts keep compact field columns. Email stays optional. Fields, validation summaries and result panels remain in normal document flow: no clipped fixed-height form or nested scrolling. The full initial card and submit action fit the verified 844px-high mobile/tablet views and 768px-high desktop view in both languages. Shorter screens, the software keyboard, enlarged text and expanded errors may require ordinary page scrolling; no fields/actions are hidden to force a viewport fit.

The public-marketing browser regression now checks the card bottom and submit button immediately after contact navigation, before any helper scroll. It also checks repeated contact clicks and login-to-contact navigation. The optional home footer UI-library link is shown only when local/testing previews are enabled; `/demo/components` has fictional UI and does not authenticate a visitor into a real workspace. Production rejects demo routes even if their flag is enabled.

Follow-up verification (2026-11-09): five targeted public browser cases passed across two runs, covering contact navigation, keyboard-trapped mobile navigation, stubbed inquiry retry/validation, all seven responsive widths (320–1440), both locales/themes and complete login visibility. Arabic dark mobile and English light desktop screenshots were inspected. Database-free tests passed (22 tests / 406 assertions), as did formatting, ESLint, Vue/TypeScript, Pint and production build. Guest HTTP checks confirmed `/admin` and `/physics-studio/dashboard` redirect to their respective logins; `/demo/components` is intentionally available locally. No application records, authentication rules or database schema changed.

## Private inboxes and permissions

| Route | Actor and scope |
| --- | --- |
| `GET /admin/contact` | Active platform admin; platform inquiries only |
| `POST /admin/contact/{inquiry}` | Same; update platform lead status/notes |
| `GET /admin/tenants/{adminTenant}/contact` | Admin with explicit tenant context; that tenant's inquiries |
| `POST /admin/tenants/{adminTenant}/contact/{inquiry}` | Admin, active tenant; update that tenant's lead |
| `GET /{teacherSlug}/contact` | Active owner of that workspace only |
| `POST /{teacherSlug}/contact/{inquiry}` | Same owner; update own lead |
| `GET /admin/settings` | Platform admin only |
| `POST /admin/settings` | Platform admin only; validated public settings |
| `GET /assets/platform/photo` | Controlled access to the deliberately public platform photo |

`ContactLeadPolicy`, explicit route context and scoped bindings enforce these boundaries. Students cannot inspect any inbox. Suspended/archived tenant management remains read-only for an authorized admin. Staff mutations require CSRF and are throttled. Statuses are `new`, `contacted`, `converted`, `closed`; closing sets `closed_at`, reopening clears it. Updates lock records, reauthorize fresh actor state and require the current optimistic `revision` (stale requests return 409).

Inboxes support server search, status filters and 20-row pagination. Vue escapes names, message text and notes. Private notes are encrypted at rest; protected DTOs explicitly expose them only to authorized staff. Private routes keep encrypted Inertia history, no-store and noindex protections. Audit rows contain actor/action/lead identifiers, never message bodies, contacts or note contents. No deletion or bulk export of inquiries is added.

## Settings and public boundaries

The platform singleton editor changes bilingual name, subtitle and bio, explicit public phone/email/address, bilingual public subjects, optional public photo and whitelisted branding. Teacher settings extend the existing editor with public email/address and branding; existing bilingual name, headline, introduction, bio, experience, subjects, grade levels and avatar remain editable through workspace Policies and transactions. Owner settings still cannot change account identities, credentials, roles, status or slugs.

`PublicSite` and `PublicTeacherCatalog` serialize public allowlists only. Login mobiles, private owner email, password/security fields, staff notes, storage paths and lead data never appear in public content. Public contact details are independent fields; there is no fallback to account contacts. Only active, published tenant profiles appear publicly. Marketing configuration selects the featured workspace and bootstraps the initial teacher; it is not a live public-content fallback.

Photos accept JPEG/PNG/WebP, up to 2 MB and 1,600 × 1,600 pixels. SVG is rejected. Files live on the private local disk and are served through controlled public-photo endpoints with `nosniff`; only approved public content is exposed. Replacement cleans up failed uploads and old files after success. Raw paths never reach public props. Use existing teacher avatar routes and validation for teacher photos.

Brand accents are `indigo` or `emerald`, with accessible token variants; arbitrary CSS/HTML is unsupported. Appearance defaults to light. An operator can explicitly configure the public default as light/dark; a visitor's saved direct-toggle choice always wins. Private pages retain their light fallback. No device-following mode or appearance menu is reintroduced.

Public pages receive escaped titles, descriptions, canonical URLs and Open Graph metadata in initial HTML and after Inertia navigation/locale changes. Canonicals use `APP_URL` plus canonical public paths, excluding tracking queries and untrusted host headers. Configure `APP_URL` to the production HTTPS origin. Student/private routes retain `X-Robots-Tag: noindex, nofollow` and initial noindex metadata; noindex complements authorization, not replaces it.

## Changed schema

Migration `2026_11_09_000011_connect_public_marketing.php` extends the existing schema without introducing nullable tenant ownership:

| Table | Changes, relationships and constraints |
| --- | --- |
| `contact_leads` | Remains non-null `tenant_id` → tenant; existing tenant/status/date indexes and FK preserved. Status CHECK now accepts `new/contacted/converted/closed`; old `read` values become `contacted`. Nullable encrypted `private_notes` TEXT and unsigned `revision` default 1 added. Existing identity/contact/message/locale/timestamp fields retained. |
| `platform_contact_leads` | Separate global table, no `tenant_id`; same status migration, encrypted notes and revision. Existing indexes retained. |
| `tenants` | Nullable `public_contact_email` VARCHAR(254), `public_address_ar/en` VARCHAR(255); `brand_color` VARCHAR(16) default `indigo`, checked enum; `default_appearance` VARCHAR(8) default `light`, checked enum. Existing public phone/profile/subject/avatar columns reused. |
| `site_settings` | Global singleton: unsigned TINYINT PK `id`, CHECK `id=1`; bilingual `name` VARCHAR(120), `subtitle` VARCHAR(200), `bio` TEXT; nullable public phone VARCHAR(16), email VARCHAR(254), addresses VARCHAR(255), private photo path VARCHAR(255), subjects JSON; checked branding/appearance with same defaults; unsigned revision default 1, timestamps. No account/tenant relationship; no unnecessary secondary index. |
| `activity_logs`, `platform_activity_logs` | Existing actor/tenant constraints retained; record inquiry updates and platform settings changes with redacted metadata. No new columns. |

`SiteSetting` is a global model with a factory and private path hidden. Migration seeds the single generic platform brand row, without creating identities or testimonials. Contact models hide private fields from implicit serialization; staff responses use an explicit DTO. Existing `Tenant::contactLeads()` relationship is reused. Rollback refuses workflow states/notes that the older schema cannot preserve; migration rollback remains a deployment operation with normal settings-column data loss. Do not roll back populated settings casually.

## Optional notification operations

Notifications are disabled by default (`INQUIRY_MAIL_ENABLED=false`). Enabling requires SMTP mailer/host, valid `MAIL_FROM_ADDRESS`, and a valid recipient: `INQUIRY_PLATFORM_EMAIL` for platform messages or the teacher owner's private account email for workspace messages. Configure SMTP credentials through environment secrets and the normal Laravel mail configuration; `MAIL_TIMEOUT` defaults to five seconds.

Notifications contain only a generic localized notice and authenticated inbox URL, not the inquiry name, phone, email, message or notes. Delivery is synchronous after database commit, with a bounded timeout; failure never rolls back the stored inquiry. Failures log only scope and lead ID. No queue infrastructure is required. Mail fakes verify opt-in and payload privacy; real SMTP delivery requires operator configuration and has not been exercised against an external recipient.

## Verification

`PublicContactTest` covers destination separation, normalization, field spoofing, server validation, honeypot, recipient-bound/minimum-age/expired tokens, shared limits, active/publication gates, alias POST rejection, cross-tenant reads/writes, student denial, encrypted notes and preserving omitted notes, optimistic conflicts, admin context, closed/reopened timestamps, optional mail, admin-only settings, independent teacher public branding, private-field allowlists, upload validation, controlled photos, escaped SEO and student noindex. It includes real-CSRF middleware checks. Keep the same disposable `APP_KEY` across seeding, PHPUnit and browser verification when sharing a verification database; encrypted staff fields cannot be read using a different key. Never replace an application key to make a test fixture readable.

Fresh migrate/seed/complete rollback/rebuild is verified only in a script-owned disposable MySQL database. The application receives a normal forward migration. Connected Playwright tests use guarded fictional identities and a disposable database, send real inquiries, review/update each inbox, save public settings, and check both languages/directions and light/dark at mobile/tablet/desktop widths. The historical public test's transport-error scenario is explicitly stubbed and is not evidence of database persistence.

Final verification: MySQL 8.4 migration/seed/rollback/rebuild and **118 tests / 1,857 assertions** passed; database-free HTTP/presentation tests **17 / 383 assertions** passed. The five targeted browser cases passed, followed by a passing responsive check after the final mobile-filter refinement. Widths 320, 390, 768 and 1,440 were checked in Arabic/English and light/dark, and mobile/desktop screenshots inspected. Prettier, ESLint, Vue/TypeScript, production Vite build and Pint passed. The normal application migration is applied; disposable databases, test servers and temporary browser credentials were cleaned up. No external SMTP delivery was performed.


## December 2026 interaction update

See [Live filters and profile editing](LIVE_FILTERS_AND_PROFILE_UX.md) for the current shared filter/navigation contract, full-page platform marketing editor, optional student interests and additive migration 000022. Existing authorization and publication boundaries remain unchanged.


## Workspace-first branding

See [Workspace branding](WORKSPACE_BRANDING.md): tenant areas use their own published identity/profile link and a discreet platform footer credit. Public/private image and publication gates remain unchanged.
