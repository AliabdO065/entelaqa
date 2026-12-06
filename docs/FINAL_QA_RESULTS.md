# Final QA results

Post-audit extension, 2026-11-10: country selectors and tenant username login are documented in [PHONE_AND_USERNAME_LOGIN.md](PHONE_AND_USERNAME_LOGIN.md). Final checks: 136 MySQL tests / 2,063 assertions, 22 database-free tests / 406 assertions, all 13 migration fresh/rollback/rebuild plus preserving occupied-table upgrade, and 23 distinct browser cases across an initial run/corrected rerun/connected-contact run. Formatting, lint, types, Pint and build passed. The extension document records initial verification setup/selector failures and their corrections; the original audit results below remain historical rather than being relabelled as this feature's test run.

Audit: 2026-11-09. Real application records/passwords and persistent MySQL files were preserved. Write/concurrency/restore/browser fixtures used owned `othtas_schema_test_*` databases. No remote deployment, physical camera check or external mail delivery was performed. Browser previews used the production build with CSP explicitly enabled.

| Check | Expected behavior | Actual / status | Command/evidence | Fix or limitation |
| --- | --- | --- | --- | --- |
| PHP presentation/security | Rendering, demo gates, preferences, safe errors, CSP/HSTS/storage and redacted logs | **PASS: 22 tests / 406 assertions** | `php vendor/bin/phpunit --testsuite Frontend` using .tools/php/php.exe | HTTPS URI test; no generic storage route; private SQL-binding log regression |
| Initial full MySQL + audit regressions | All tenant/auth/domain constraints and summary/security changes | **PASS: 125 tests / 1,902 assertions** before final throttle regression | Explicit owned-MySQL PHPUnit run | Two new fixture CHECK violations fixed by supplying valid audit actors, not weakening constraints |
| Focused final regressions | Stale actor/current hash, scoped summaries/formula/bounds/index, publication query scaling and rate-bucket isolation | **PASS: 8 tests / 59 assertions** | MySQL suite `--filter FinalAuditTest` | Ten failed resets/blocked eleventh do not starve unrelated CSV preview |
| Final full MySQL | All latest tests together after final backend fixes | **PASS: 126 tests / 1,916 assertions** | `scripts/verify-schema.php --keep` with explicit SCHEMA_TEST_* | All latest backend regressions included |
| Migrations | Fresh create/seed, complete rollback/rebuild, no application reset | **PASS: all 12 migrations** in the final verification | `scripts/verify-schema.php`; independent 000012 down/up also passed | Application DB untouched during this audit; new index pending there intentionally |
| Concurrent exams | One active attempt/final exact result/no duplicate answers | **PASS** | `verify-assessment-concurrency.php` through guarded fixture preparation | Independent PHP processes/MySQL connections, not a capacity benchmark |
| Concurrent tasks | Identical retries create one transition; competing updates give one success/one 409 | **PASS** | `verify-task-concurrency.php` | Independent connections; revision history preserved |
| Entire browser suite | Real/demo functionality, roles, direction/themes/responsive/keyboard | Initial **56 PASS / 3 FAIL of 59**; corrected rerun **3 PASS**; **59 distinct cases verified across runs** | `npx playwright test --reporter=list`, then targeted final-audit/foundation/CSV rerun | Fixed real CSV 429 and mobile header overflow; isolated theme fallback from a previously configured public default. Not one uninterrupted 59-pass run |
| QR software | Actual generated image decoding, protected navigation, confirm/correct/rotate/fallback | **PASS: all 5 QR browser cases** plus server tests | qr-attendance.spec.ts; QrAttendanceTest | Camera denial/absence simulated; hardware not claimed tested |
| Locale/themes/responsive | Actual translations/lang/dir, light/dark, no overflow, keyboard/focus | **PASS** at 320–1440 including tablet, RTL/LTR and both themes | All module matrices; final staff overview rerun | Owner reconfirmed two themes; approved design retained |
| Production CSP | Real app flows with same-origin scripts/fonts/workers | **PASS** | SECURITY_CSP_ENABLED=true; final-audit captures runtime/CSP errors | Hosting TLS/static-response headers still pending |
| Backup/restore | Fictional dump/import preserves every table's rows and integrity metadata | **PASS: 37 tables**; final repeat cleaned without warning | `verify-backup-restore.php` with explicit verifier/client paths | First Windows deferred-handle cleanup warning fixed by explicit handle closure. No real/off-host/media restore claim |
| Composer manifest/platform | Valid configuration and installed PHP/extensions | **PASS** | `composer validate --strict`; `composer check-platform-reqs` with PHP 8.4 | Hosting web PHP/OPcache not verified |
| Dependency advisories | No known locked advisories or invalid installed tree | **PASS: npm 0 vulnerabilities; Composer advisories/abandoned empty; npm tree valid** | `npm audit --json`; `composer audit --locked --format=json`; `npm ls --all --json` | Registry retry succeeded; no forced upgrades or dependency changes |
| Formatting/lint/types | Configured checks succeed | **PASS** | npm format:check/lint/types:check; Pint --test | Formatting failures during edits corrected |
| Production build/assets | Optimized local asset build succeeds | **PASS** | `npm run build`; `node scripts/measure-assets.mjs` | Cold public JS exceeds a soft engineering budget; actual metrics in audit report |
| Production caches | Config/route/Blade caches compile without changing the local app's caches | **PASS** | `artisan config:cache`, `route:cache`, `view:cache` with isolated APP_CONFIG_CACHE/APP_ROUTES_CACHE/VIEW_COMPILED_PATH and placeholder secrets | Windows cache-path override first used an unsupported absolute form; relative isolated paths passed and temporary files were removed |
| Production preflight on workstation | Refuse development settings without exposing values | **PASS negative check: exit 1 expected** | `php artisan app:check-production` | Local/debug/HTTP/cookie/demo/CSP/bootstrap settings correctly flagged; not a hosting-ready result |
| Private-file HTTP probe | Public root never serves .env | **PASS locally: 404** on 8001; Apache port 80 unavailable | Status-only HTTP probe; contents not printed | Real hosting root/aliases still need validation |

## Realistic workflow evidence

| Workflow | Evidence | Result |
| --- | --- | --- |
| A: Admin login/create teacher/student/group/records | Real teacher provisioning and explicit tenant academic/student browser views; teacher/student/academic feature suites | PASS across tested module journeys; no tenant impersonation |
| B: Teacher groups/student/lesson/attendance/exam/task | Actual academic/enrollment/generation, student create/CSV, QR/manual attendance, manual/online exam and task browser cases | PASS |
| C: Student portal/schedule/task/exam/released score | Real password change, calendar/portal/task history, saved/submitted exam, staff written review and released result cases | PASS |
| D: Cross-tenant and peer manipulation | Direct HTTP tests for students/groups/sessions/cards/attempts/results/tasks/inquiries and escalation | PASS with safe 403/404/validation denials |
| E: Staff reset/new password/old login and session invalidation | StudentManagementTest + AuthenticationTest/current-operator-hash regression; real initial-password/change browser journey | PASS HTTP/hash/session checks; no old plaintext retrieval |
| F: Decode/lookup/identity review/confirm/duplicate safety | Actual browser decoder/confirmation/correction plus server eligibility/idempotence/history tests | PASS software; physical scanning BLOCKED pending device |

## Environment checks not executed

| Test | Status | Required evidence |
| --- | --- | --- |
| Actual hosting HTTPS/proxies/root/permissions, production cookies/caches and load | BLOCKED | Approved target/staging/release verification |
| Hosting scheduler and monitoring | BLOCKED | Observe cron expiry/overlap/failure handling |
| Physical phone camera/printed QR on final HTTPS origin | BLOCKED | Device/paper/permissions/focus and physical identity review |
| External SMTP if enabled | BLOCKED / optional | Operator-controlled configured mailbox test |
| Encrypted off-host DB/media/key recovery and retention/RPO/RTO | BLOCKED | Approved destination/policy and complete recovery rehearsal |

Do not sum overlapping runs or equate simulated hardware/local restore/build/preflight with production operation. Verdict: **CODE VERIFIED — DEPLOYMENT VALIDATION PENDING**. Final PHP totals: 148 distinct tests, 2,322 assertions across the separate 126-test MySQL and 22-test presentation suites.

After the final compact mobile KPI and real-directory-label refinement, the staff responsive/CSP case passed again. Desktop and Arabic mobile screenshots were inspected. The final production build, formatting, zero-warning ESLint, TypeScript and Pint checks passed. Both owned verification databases, restore destinations, temporary test servers, placeholder cache files and private browser credential file were removed; the application DB/server and persistent MySQL service were preserved.
