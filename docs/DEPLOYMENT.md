# Deployment on one PHP/MySQL host

For the owner's target of 20 workspaces / 2,000 registered learners, see [the Arabic hosting, capacity and operating budget plan](HOSTING_AND_CAPACITY_PLAN_AR.md), dated 2026-12-05. Its infrastructure, load-test thresholds and recovery objectives are proposals, not deployed settings or verified production capacity.

Current implementation (2026-12-04): optional assistant accounts and per-teacher student/educational isolation are documented in [TEACHER_TEAM.md](TEACHER_TEAM.md). This supersedes earlier one-teacher-only/proposal wording; the single owner, separate admin guard and one-database boundaries remain.


Portfolio presentation extension: normal additive migration 000020 adds nullable team cards; private storage backup must include `portfolio/{tenant}/team` photos. No memberships/roles are added and no profiles are automatically published. See [PORTFOLIO_AND_PROGRESS_UX.md](PORTFOLIO_AND_PROGRESS_UX.md).

File library extension: apply non-destructive migration 000019, keep `storage/app/private` outside the public web root, and back it up with database metadata. Configure PHP upload limit at least 5M and POST limit at least 8M (plus matching proxy/server body limits), then restart PHP. Archived files still count toward the 200 MiB workspace allowance; no automatic purge or public storage serving is introduced. See [LEARNING_RESOURCES.md](LEARNING_RESOURCES.md).

Finance extension: apply the normal non-destructive migration 000018 after the usual deployment checks. The existing Laravel scheduler now runs `finance:accrue` hourly with overlap protection; retain the host's every-minute `schedule:run` cron. Authorized finance screens also perform a bounded CSRF-protected POST calculation on opening, so interactive local use does not need a separate worker. Calculation derives dues only; it never fabricates receipts. Do not run finance factories/sample receipts against application data. [FINANCE.md](FINANCE.md) defines lifecycle stopping, historical corrections and monetary/reporting rules.

The code audit is documented in [FINAL_AUDIT_REPORT.md](FINAL_AUDIT_REPORT.md). This is an operator runbook, not evidence of an actual deployment. No production server was changed or deployed during the audit. Use [PRODUCTION_CHECKLIST.md](PRODUCTION_CHECKLIST.md) as the release gate.

## Runtime and topology

Use PHP 8.4+ with the installed Composer platform requirements, PDO MySQL, mbstring, OpenSSL, fileinfo, DOM/XML, ctype and sessions. Enable OPcache on the hosting PHP runtime. The workstation's verified PHP is 8.4.27; CLI and web PHP must match. Use maintained MySQL 8.4, InnoDB, utf8mb4 and UTC; MariaDB/SQLite are not substitutes for this schema. Run `composer check-platform-reqs --no-dev` on the deployment host. Development/build uses Node 22.13+ in 22.x or Node 24+; Node is unnecessary for serving the built application.

One Laravel installation serves all tenants from one database. File sessions/cache and synchronous bounded actions are the supported single-host configuration. No Redis, queue worker, SSR daemon, video service or extra database is required. Multi-host/session-driver changes require an explicitly tested architecture change. SMTP is optional, not a registration or password-delivery dependency.

## Prepare a release

1. Establish version control/release identification before the first hosted release. This workspace currently has no `.git` repository. Preserve existing work; do not scaffold or initialize over application data. Include both lockfiles and third-party notices.
2. Run the checks in FINAL_QA_RESULTS on an isolated verification database. Build assets with `npm ci` then `npm run build` in CI/development. Never use a Vite development server in production.
3. Install PHP dependencies for production with `composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction`. Do not run `composer update` or forced npm audit fixes during deployment. Recheck dependency advisories at release time.
4. Exclude `.env*` secrets, `.tools/`, `node_modules/`, test data/results, screenshots, development servers and temporary dumps from the release. Supply `vendor/` through the production install and `public/build/` through the reviewed build. Private assets and runtime storage belong outside replaceable release directories.
5. Take a consistent database/private-storage backup and verify a recovery point before migration. See [BACKUP_AND_RECOVERY.md](BACKUP_AND_RECOVERY.md).

## Server and environment

The web document root must be **the application's `public/` directory**. Never expose the repository root through an alias or a parent shared-hosting directory. Deny dotfiles except approved `.well-known` infrastructure. Disable indexes and PHP execution in any upload directory. A deployment archive, SQL dump, `.env`, application key, session/cache file and Composer manifests must not be reachable by HTTP.

The web user needs read access to code/vendor/build and write access only to `storage/` and `bootstrap/cache/`. Use an application-specific service user/group; typical Unix modes are 0750 directories and 0640 files where compatible with the host, and 0600 for secrets. Do not use 0777. Configure actual hosting ownership/ACLs rather than blindly copying chmod commands.

Configure TLS and redirect HTTP to HTTPS at the web server. For a reverse proxy, trust only its actual addresses and correct forwarded scheme/host headers; do not use an unreviewed trust-all proxy setting. Set the canonical origin before printing QR cards. The app emits HSTS only on secure production requests, with no automatic subdomain commitment. Static-file responses need the equivalent headers at the web server.

Minimum production environment (placeholders, never production credentials):

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-approved-domain.example
APP_KEY=<independent deployment secret>
APP_LOCALE=ar
APP_FALLBACK_LOCALE=en
DB_CONNECTION=mysql
DB_HOST=<approved host>
DB_PORT=3306
DB_DATABASE=<single application database>
DB_USERNAME=<restricted application user>
DB_PASSWORD=<deployment secret>
SESSION_DRIVER=file
SESSION_SECURE_COOKIE=true
SESSION_ENCRYPT=true
CACHE_STORE=file
QUEUE_CONNECTION=sync
LOG_CHANNEL=stack
LOG_STACK=daily
LOG_LEVEL=warning
LOG_DAILY_DAYS=14
FRONTEND_DEMO_ENABLED=false
SECURITY_CSP_ENABLED=true
INQUIRY_MAIL_ENABLED=false
```

Generate a new `APP_KEY` only for a new empty installation. Preserve it on upgrades and recovery: guardian contacts, inquiry notes, cookies and tokens depend on it. Store it separately from encrypted off-host backups with restricted recovery access. Never use the public PHPUnit key on hosting. Changing the key is a planned security operation, not a generic repair command.

Use separate least-privilege runtime and migration/backup credentials. Runtime needs only the application database's required data privileges, not global CREATE/DROP, FILE or administrative privileges. Reviewed migrations need schema privileges; backup credentials need the documented dump privileges. Do not serve requests using MySQL root.

All learner photos and teacher/platform uploads use `storage/app/private` and controlled controllers. **Do not create a public storage symlink for private files.** Generic signed local-disk serving is disabled. Public marketing images are deliberately exposed only through their dedicated validated routes.

## Migrations, caches and provisioning

During a controlled deployment window, stop new exam/task/attendance writes through maintenance mode, drain existing requests, and apply reviewed migrations with migration credentials:

```sh
php artisan down
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan app:check-production --database
php artisan up
```

Do not blindly run this sequence against a live site. Confirm the target/environment, backup and maintenance window first. Route/config/view caching must be tested in the release directory; never clear a live cache merely to validate it. Remove old `public/hot`. Migration `000012` adds only the activity feed's `(occurred_at,id)` index; assess MySQL DDL locking/time for a large existing activity table. It was verified in disposable databases and was not applied to the existing local application database during the audit.

For a new installation only, securely provide INITIAL_ADMIN_MOBILE/PASSWORD/NAME_AR/NAME_EN and run `php artisan db:seed --class=InitialSuperAdminSeeder --force`. The initial password requires 16+ characters, mixed case, digit and symbol, at most 72 bytes. Existing admins are never overwritten. Remove temporary environment passwords and rebuild config cache immediately; first login requires password change. Do not copy browser fixtures or run `SampleDataSeeder` in production.

Create teachers through the authorized admin UI. If explicitly choosing the initial operator's mobile for a separate owner identity, use `workspace:initialize-first --admin=ID` once in a private terminal. Its newly generated owner password is independent and displayed once. Re-running is not a reset. Avoid terminals/CI systems that record this one-time credential response.

## Scheduled work and optional mail

Install one cron entry, using the actual application path and supported PHP binary:

```cron
* * * * * cd /srv/athar/current && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

`assessments:expire` finalizes abandoned attempts from saved answers. Opening/closing/duration gates remain authoritative on writes even when cron is delayed. Verify a real scheduled run, overlap locking and monitoring on hosting; `schedule:list` alone does not prove cron execution. No queue worker is required by current workflows.

For email notices, explicitly configure SMTP host/port/encryption/credentials and MAIL_FROM_ADDRESS, INQUIRY_PLATFORM_EMAIL and INQUIRY_MAIL_ENABLED=true. MAIL_TIMEOUT defaults to five seconds. Workspace notices go to the owner's private account email. Notices contain only a generic authenticated inbox link, never inquiry content or credentials. Perform a consented delivery/failure test with an operator-controlled address; no external email was sent during QA.

## Post-deployment verification

Run `php artisan app:check-production --database` under the hosting runtime. It is read-only and prints labels/pass-fail, never secret values. A passing result is not a deployment certificate. Verify all manual gates in PRODUCTION_CHECKLIST: HTTPS/proxies, denied private files, cookie attributes and CSRF, all role journeys, tenant tampering, scheduler expiry, printing/physical camera, actual backup recovery, production mail if enabled, and agreed load/retention requirements.

Recheck public canonicals and localized descriptions, private noindex/no-store and the CSP in a real browser. The CSP allows local scripts/fonts, inline component styles, same-origin requests and local/blob camera workers; it blocks arbitrary scripts, external framing and plugins. No third-party analytics/fonts/QR services are required. Light/dark only is the owner-approved behavior.

Primary operating reference: [Laravel 13 deployment guidance](https://laravel.com/framework/docs/deployment). Installed source and lockfiles define the tested runtime behavior; inspect provider-specific PHP/MySQL/TLS support before choosing hosting.


## December 2026 interaction update

See [Live filters and profile editing](LIVE_FILTERS_AND_PROFILE_UX.md) for the current shared filter/navigation contract, full-page platform marketing editor, optional student interests and additive migration 000022. Existing authorization and publication boundaries remain unchanged.

## Explicit shared-hosting trial ? 2026-12-13

The owner requested a small upload package to try on cPanel with MariaDB 11.4.13. See [CPANEL_UPLOAD_AR.html](CPANEL_UPLOAD_AR.html). This narrowly adds opt-in `MARIADB_TRIAL_ENABLED` version gating, CHECK-drop/regex dialect adaptations and a warning in the read-only preflight. Existing installations are not migrated or reseeded during packaging, and MySQL remains the verified production target. No MariaDB integration certification is claimed; run normal migrations against a new host-only trial database and stop on the first error. Never remove tenant constraints to make a deployment succeed. `SITE_NOINDEX=true` plus a trial-only robots file keeps this preview out of search indexes. The build tool installs locked no-dev dependencies into a private staging directory, verifies runtime bootstrap and archive contents, then deletes only its own staging tree. The current repository exists; the earlier no-Git note in this runbook is historical.

Dialect references: [MariaDB ALTER TABLE](https://mariadb.com/docs/server/reference/sql-statements/data-definition/alter/alter-table), [MariaDB REGEXP](https://mariadb.com/docs/server/reference/sql-functions/string-functions/regular-expressions-functions/regexp).

## Complete upload scope (2026-12-19)

The owner's upload request covers safe migration review/application, release/cache steps and verification without another authorization question. The owner declined database backups for this workflow. Existing data, constraints and deployment failure handling remain protected; no fresh/reset/rollback or destructive changes are authorized.

The confirmed production application is /home/bilamzhl/entelaqa/entelaqa. The alt-PHP 8.4.29 CLI required process-local -d extension=dom. The owner confirmed migration 000025 completed, and main deployment run 50479979122 then succeeded on attempt 2. Failed run 50479570132 was an ops-branch access diagnostic, not that deployment.

The trusted deployment SSH identity rejects arbitrary maintenance commands. One-time server-side setup is still required before claiming automatic migration execution. Inspect the existing deploy-entelaqa script and restricted-command dispatcher before changing them, preserve bounded privileges, failure handling and maintenance behavior, and test with the actual hosting runtime.

## Owner-authorized automatic migrations (2026-12-19)

The owner explicitly replaced per-release marker approval with automatic pending migrations on each deployment. Review migrations before uploading; destructive schema/data changes remain outside this authorization. Do not run fresh/reset/rollback or create database backups in this workflow.

Run `scripts/enable-auto-migrations.php` once using the hosting PHP binary, passing `/home/bilamzhl/deploy/entelaqa.sh`. The installer only accepts the reviewed dispatcher layout, validates Bash syntax and atomically replaces the script while preserving permissions. It removes the marker-file approval block and initializes `migration_needed=1`, so pending database migrations are checked even when release files are unchanged. Laravel's migration table skips migrations already applied. Existing SSH command restrictions, archive checks, locking, maintenance, deployment failure handling and cache steps remain untouched. No database or deployment command is executed by the installer, and it does not create a database backup. The existing code rollback copy in the server script remains unchanged.

GitHub Actions continues to use `deploy-entelaqa`; no new SSH privileges or secrets are needed. Installation requires cPanel Terminal because the deployment identity cannot modify its dispatcher. This source change is preparation only: confirm installer output and verify a subsequent real deployment before claiming automation is active. If the dispatcher differs, the installer stops without changes; inspect it instead of forcing replacements.

Validation: `node --test tests/frontend/automatic-migrations.cjs`. Set PHP_BINARY and BASH_BINARY when using a different local runtime.
