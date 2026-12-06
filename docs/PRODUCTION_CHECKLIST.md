# Production release checklist

The code verdict and exact QA evidence live in FINAL_AUDIT_REPORT and FINAL_QA_RESULTS. Items below require a named operator and recorded evidence; unchecked hosting items are not silently treated as passing.

## Verified in the local code audit

- [x] Independent admin/tenant guards, route-resolved tenancy, Policies and nested bindings.
- [x] Negative guest/role/tenant/peer reads and writes, disabled registration and credential rotation tests.
- [x] Decimal/integer grading, deadline/release gates, immutable publication and independent-connection race checks.
- [x] QR identification with explicit attendance confirmation, eligibility, duplicate safety, correction history and rotation.
- [x] CSV validation/preview/import, one-time secrets and staff-only encrypted data.
- [x] Real public inquiries/settings, CSRF, honeypot, limits and scoped inboxes.
- [x] CSP/header coverage, redacted SQL error reporting and no generic private storage route.
- [x] Locked migrations/constraints, production asset build and dependency audits.
- [x] Arabic RTL/English LTR, approved light/dark, responsive and keyboard browser verification.

## Hosting and owner gates before real learners

- [ ] Agree operating jurisdiction/consent, necessary PII, retention/deletion policy, backup retention and access. Do not invent legal retention periods or purge history automatically.
- [ ] Agree expected simultaneous exams, acceptable response times and a representative load test. Tenant-level serialization favors correctness; no hosting-capacity claim has been measured.
- [ ] Choose supported PHP/MySQL hosting; verify CLI/web PHP/extensions/OPcache and actual MySQL patch support.
- [ ] Identify and version the release; review migration `000012` and its index build on the real table size.
- [ ] Back up database, private files and key; validate encrypted off-host retrieval and a full restore/recovery rehearsal.
- [ ] Set document root to public/, correct ownership/ACLs, no public storage symlink for learner photos, and no exposed secrets/dumps/archives/development tooling.
- [ ] Configure HTTPS, canonical APP_URL, only actual trusted proxies and correct scheme/host forwarding. Verify camera permissions on the intended HTTPS domain/device.
- [ ] Configure production environment, debug off, independent persistent APP_KEY, restricted DB user, Secure/HttpOnly/SameSite cookies, file cache/sessions and sync queue.
- [ ] Disable demos, Vite hot/development server and Inertia recording. Remove initial plaintext environment credentials and rebuild caches. Never seed sample accounts on production.
- [ ] Configure daily rotated logs, restricted access, disk monitoring and the agreed log-retention policy; do not record sensitive request/response bodies in hosting/APM tools.
- [ ] Build/release reviewed assets, install locked production PHP dependencies and test config/route/view caching in the release directory.
- [ ] Apply normal migrations during an approved maintenance window, then run `app:check-production --database`. A successful preflight does not replace this checklist.
- [ ] Configure and observe real cron execution of `schedule:run`/`assessments:expire`, overlap locks and failure monitoring.
- [ ] If mail is enabled, configure SMTP/from/recipient secrets and verify operator-controlled delivery/failure behavior. Otherwise leave it off; stored leads still work.
- [ ] Repeat role journeys and cross-tenant tampering over production HTTPS with authorized test identities; confirm session/CSRF/reset behavior and private no-store/noindex.
- [ ] Verify real printed QR scanning, device focus and physical identity review; automated decoder/fallback tests are not a hardware test.
- [ ] Verify public content/contact details, Arabic/English SEO, accessibility at 200% zoom, contrast with real uploaded branding, and mobile performance on target hosting.
- [ ] Approve the release and recovery plan explicitly. No automatic deployment is part of this audit.

The current workstation intentionally retains local HTTP/debug/demo development settings and existing operator bootstrap configuration. These are not a production configuration and were not silently rewritten. Preflight correctly reports the remaining environment failures without printing their values.
