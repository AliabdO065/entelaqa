# Session authentication and authorization

Current implementation (2026-12-04): optional assistant accounts and per-teacher student/educational isolation are documented in [TEACHER_TEAM.md](TEACHER_TEAM.md). This supersedes earlier one-teacher-only/proposal wording; the single owner, separate admin guard and one-database boundaries remain.


2026-11-10 update: [PHONE_AND_USERNAME_LOGIN.md](PHONE_AND_USERNAME_LOGIN.md) extends tenant login to a choice of mobile or username, adds staff-managed per-tenant identifiers and separates country selection from national phone entry. Known-account throttling is shared across both methods. Administrator sign-in remains mobile-only; no public registration or identity linking is added. This supersedes phone-only tenant-login descriptions below.

Final audit update (2026-11-09): [STAGE_COMPLETION_MATRIX.md](STAGE_COMPLETION_MATRIX.md) and [FINAL_ARCHITECTURE_SUMMARY.md](FINAL_ARCHITECTURE_SUMMARY.md) are the current implementation inventory. Older milestone/future-tense statements below are historical and do not override the delivered domain contracts. Deployment and remaining environment gates are in [DEPLOYMENT.md](DEPLOYMENT.md) and [OUTSTANDING_ISSUES.md](OUTSTANDING_ISSUES.md).

Implemented against the existing Laravel 13 / Inertia 3 installation without new dependencies or replacing the login design. Laravel session guards and Policies follow the [official authentication](https://laravel.com/framework/docs/13.x/authentication) and [authorization](https://laravel.com/framework/docs/13.x/authorization) contracts.

## Identity boundaries

`web` authenticates `users` with a required tenant. `admin` authenticates `platform_admins`, never a tenant user. The same browser may hold both identities; logging out of one rotates the session ID and CSRF token while retaining the other identity. One tenant identity is allowed per browser session. Switching tenants requires explicit logout; login never silently changes the workspace of an authenticated account.

`IdentitySession` resolves an active, undeleted tenant from the canonical route slug into request-scoped `TenantContext`. Protected requests then authenticate the matching guard, check account/tenant lifecycle and `auth_version`, reject a tenant mismatch with 404, and enforce the first-password-change gate. This middleware runs before `SubstituteBindings`. Explicit bindings scope student slugs to the tenant and result IDs to the already-bound student. Admin student IDs bind inside their explicit target tenant. Missing context fails closed.

Policies authorize owner workspace access, student ownership, released results, platform overview and explicit administrator inspection. There is no global administrator bypass, impersonation, or implicit admin-to-owner identity conversion. Another student's profile/result and cross-tenant URLs return 404; a student's attempt to use their owner's directory/dashboard returns 403. Guest GETs redirect to the correct login before private binding or serialization.

## Implemented route surface

| Routes | Behavior |
| --- | --- |
| `GET, POST /{teacherSlug}/login` | Database-backed active tenant; branding allowlist; mobile/password login |
| `GET, POST /admin/login` | Separate platform identity |
| `POST /{teacherSlug}/logout`, `POST /admin/logout` | Guard-specific logout, session rotation, CSRF renewal, Inertia history clearing |
| `GET, PUT /{teacherSlug}/change-password`, `GET, PUT /admin/change-password` | Authenticated own account only; accessible during mandatory change |
| `GET /{teacherSlug}/dashboard`, `GET /{teacherSlug}/students` | Policy-protected, tenant-filtered, paginated student directory |
| `GET /{teacherSlug}/{studentSlug}` | Matching student or own tenant owner |
| `GET /{teacherSlug}/{studentSlug}/{grades\|attendance\|tasks\|exams}` | Own scoped read-only records, bounded to 50; published, non-revoked assignments only |
| `GET /{teacherSlug}/{studentSlug}/grades/{result}` | Tenant + student nested binding; students require both result and assessment release timestamps; owners may inspect their tenant's unreleased marks |
| `GET /admin`, `GET /admin/tenants/{adminTenant}` | Protected platform listing and explicit target tenant directory |
| `GET /admin/tenants/{adminTenant}/students/{adminStudent}` | Scoped profile inspection; redacted platform audit event |

No registration, public recovery or contact POST endpoint is installed. No teacher/student can submit a role, tenant, account status or account ID through authentication/password forms. Credentials/status/role remain guarded against generic mass assignment. Other routes in `ROUTES_AND_PERMISSIONS.md` are still planned; this milestone does not enable provisioning, admin password resets, submissions, grading or attendance writes. Only password changes mutate existing accounts. The private landing views use real allowlisted database responses; `/demo/*` remains fictional and gated. The full preview layouts are not presented as functioning business workflows.

## Credentials, phones and sessions

- `PhoneNumber` maps Arabic and Persian digits, removes allowed spacing/formatting, accepts `00` as international prefix and normalizes local Egyptian mobile input to `+20`. Explicit international numbers use E.164-shaped storage (8–15 digits after `+`, no leading zero). Egyptian mobiles use the application's accepted `010/011/012/015` national shapes. This is syntax validation, not proof of ownership, allocation or carrier validity. Other countries require an explicit country prefix. Model mutators apply the same canonicalization to tenant users and admins; existing imported data should be checked before enabling login.
- Tenant lookup always includes `tenant_id` and normalized mobile; administrator lookup uses its separate table. Each tenant's credentials remain independent. Error text is generic for unknown/wrong-password/unavailable accounts; a dummy bcrypt check avoids a fast nonexistent-account branch. Hash verification/rehashing and last-login writes lock the account in a transaction.
- Login has a 30 requests/minute IP limiter and a five failed attempts/minute tenant+mobile+IP limiter. Phone-based limiter identifiers are hashed. Successful login clears its failure counter, regenerates the session ID and clears untrusted intended redirects. Post-login destinations are derived from the authenticated account, never a submitted URL.
- Password changes require the current password, confirmation and a different 12+ character password with mixed case and a number. Bcrypt inputs are limited to 72 bytes and reject NUL to prevent truncation and hashing errors; generated factory secrets fit this limit. A transaction locks the account, changes its hashed password, clears the initial-change flag, increments `auth_version`, clears remember tokens and writes a secret-free audit event. Other sessions fail their version check on the next protected request. Admins have the same gate and revocation rules.
- All browser mutations retain Laravel's web CSRF/origin protection. No exemptions are added. Sessions use file storage by default for a single-host deployment, HttpOnly and SameSite=Lax; production forces Secure cookies. HTTPS is required in production. The application does not configure hosting TLS or trusted proxies; configure trusted proxies only for the actual deployment topology. Restrict filesystem access to session/cache/config files.
- Protected/auth responses are private/no-store and noindex. Inertia history is encrypted on these pages and cleared across login/logout/password changes. The login and password forms use unremembered `useForm` instances, never send credentials in props, and clear passwords after requests and on unmount. Password/current-password/confirmation are excluded from Laravel validation input flashing by the framework. No remember-me or persistent login feature is enabled.

## Initial administrator

1. Migrate the intended database normally, with reviewed deployment credentials. Do not use a destructive fresh migration on an existing database.
2. Supply `INITIAL_ADMIN_MOBILE`, `INITIAL_ADMIN_PASSWORD`, `INITIAL_ADMIN_NAME_AR` and `INITIAL_ADMIN_NAME_EN` securely through deployment environment variables. The password must be 16+ characters, mixed case, a digit and symbol, at most 72 bytes. Do not copy a test password into production.
3. Run `php artisan db:seed --class=InitialSuperAdminSeeder --force` (the default `DatabaseSeeder` now calls this seeder). Existing matching administrators are never changed or reactivated. If any other/archived administrator already exists, initial provisioning refuses to add or restore an identity.
4. Remove the one-time environment password and rebuild configuration cache. Environment-derived secrets can otherwise remain in cached configuration. Sign in at `/admin/login` over HTTPS and change the initial password.

`SampleDataSeeder` remains an explicitly invoked local/testing-only fixture seeder with random inaccessible passwords, not the production default. No initial administrator was created in the application database during implementation. Tenant/owner provisioning remains the next business-workflow milestone. Public marketing configuration alone no longer creates an available tenant login: a matching active database tenant is required.

## Verification

`tests/Database/AuthenticationTest.php` runs in the MySQL suite, under the same explicit disposable-database guard as schema tests. It covers independent duplicate phones, wrong workspace credentials, guest redirects, registration/recovery absence, scoped profile/result access, publication gates, cross-tenant password writes, escalation/mass assignment, throttling, status/archive checks, session regeneration, forced password changes, version revocation, guard coexistence/logout isolation, unsafe intended redirects and secure seeder behavior. CSRF tests explicitly override Laravel's test-mode bypass and verify 419 rejection and successful token-protected login.

Run `scripts/verify-schema.php` with separate `SCHEMA_TEST_*` credentials as documented in `SCHEMA_IMPLEMENTATION.md`; it never uses the application database. `--keep` retains only that run's disposable database for investigation/browser checks. For browser checks, explicitly select that database with testing environment variables, set `RUN_MYSQL_SCHEMA_TESTS=1` and a private `AUTH_BROWSER_PASSWORD`, then run `scripts/prepare-auth-browser.php` once and Playwright. Setup refuses existing tenant data and creates only the fictional `physics-studio` fixture. The real-login browser test consumes and changes that disposable password. Use a dedicated `PLAYWRIGHT_PORT` to avoid a preexisting development server. Playwright starts PHP's development server directly in `public/` with Laravel's official router, preserving the supplied test environment without an Artisan reload wrapper. The full public browser suite now needs this tenant because real tenant login requires a database. Never point browser fixture setup at a production database.

No migration changes are required: the prior identity schema already includes the guards' credential/status/version columns, tenant uniqueness and composite foreign keys. Future account reset/provisioning actions must reuse the phone normalizer, policy/context checks, password-byte rule and session-version revocation rather than adding public recovery or trusting request identity fields.

### Initial teacher workspace and unavailable links

The configured `physics-studio` marketing template does not itself create a tenant or teacher account. After an operator explicitly chooses the initial owner, `php artisan workspace:initialize-first --admin=ID` provisions the configured featured workspace and a separate owner using that administrator's mobile and names. An active platform-admin Policy authorizes the bootstrap; a transaction creates the tenant, owner and secret-free tenant audit event. The owner receives a cryptographically generated independent temporary password, displayed only in the console invocation, and must change it on first login. No password is copied from the administrator. Existing/archived slugs are refused without changing credentials. This is an operator-only bootstrap command, not public registration or general tenant-management UI.

Browser GET errors with status 403/404 now render the bilingual `HttpError` Inertia page with the actual HTTP status and private/no-store headers, including when tenant resolution fails before normal Inertia middleware. JSON and mutation error contracts remain unchanged. This prevents the development HTML-error modal from replacing normal navigation while preserving server-side denial of unknown/inactive tenants.

Verification on 2026-11-08: isolated MySQL fresh/rollback/rebuild plus 38 schema/auth/bootstrap tests (606 assertions), 17 database-free HTTP tests (382 assertions), two browser entry/error scenarios, Pint, Prettier, TypeScript, ESLint and production build passed. The production-data bootstrap was performed only after the isolated checks passed. The teacher-entry link was then verified on the actual local workspace in desktop/mobile Arabic RTL views. No student fixtures were created in the application database.

For an explicit repeat of the browser suite, `prepare-auth-browser.php --reset-browser-password` resets only its recognizable single-owner fictional browser fixture inside the selected disposable database; it refuses other existing tenant structures. This is test tooling, not an account-management endpoint.

### Recorded verification, 2026-11-07

- MySQL 8.4.13: fresh migration, rollback and rebuild succeeded. Schema suite: 14 tests / 261 assertions; final authentication suite: 20 tests / 313 assertions, including the owner's unpublished-result permission.
- Database-free frontend HTTP suite: 14 tests / 357 assertions.
- Pint, Prettier, ESLint, TypeScript, production build, Composer validation and platform requirements passed. No dependency was added.
- Browser run: 26 scenarios passed; the login-error assertion was corrected to wait for the new server validation message rather than matching stale alerts during the redirect. The corrected scenario passed in isolated reruns, including with the final direct-PHP test server. All 27 distinct scenarios were verified. Arabic/English, light/dark, mobile/desktop and keyboard checks ran; login screenshots were visually inspected. In this managed Windows environment, test-server teardown needed explicit termination of the verified temporary PHP processes after the assertions completed.
- The owned disposable database was dropped and its isolated MySQL server shut down. The application database and `.env` were not modified; no production administrator or known tenant password was created.

### First-login identifier hydration (2026-12-16)

User tenant_id is explicitly cast to integer so PDO drivers returning numeric foreign keys as strings cannot cause a false strict-identity mismatch and 404 on the mandatory password form. Strict tenant comparison, account lifecycle, session versions and forced password changes remain enabled. A regression reproduces the 404 with string-hydrated tenant_id before the cast; owner/instructor form access and cross-tenant denial remain covered. Production driver values have not been inspected, so this is a reproduced compatibility defect, not a verified production diagnosis.
