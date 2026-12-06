# Directory and assessment scaling improvements

2026-12-05 planning follow-up: [HOSTING_AND_CAPACITY_PLAN_AR.md](HOSTING_AND_CAPACITY_PLAN_AR.md) records the owner's 20-workspace / 2,000-learner target and proposed hosting/load-test budget. Fresh owned-MySQL probes passed same-student uniqueness, independent-student locking, eight concurrent assessment cycles (1.43s wall, 326ms median / 446ms slowest domain cycle), and concurrent task progress/revision history. These are local domain checks, not HTTP throughput or production capacity. No application records/configuration or production infrastructure changed.

Mixed-language search correction (2026-12-03): [SEARCH_STABILITY.md](SEARCH_STABILITY.md) prevents Unicode patterns reaching ASCII identifier comparisons, including explicit identifier modes and broad directory/finance/candidate searches, without converting indexed columns or changing tenant boundaries.

Implemented 2026-11-17 without new dependencies, infrastructure or account changes.

## Directories

The platform student directory sends at most 20 workspace choices per page, plus the current selected workspace if it is outside that page. `workspace_search` searches workspace/owner names and workspace slug; `workspace_page` pages those choices independently of the student table. Selection remains explicit admin tenant context. Tenant owners cannot use these platform filters. Empty searches and archived workspace choices retain existing permission behavior.

Student and teacher directories accept an allowlisted `search_by` mode:

- `all`: existing contains search, including names, unchanged for compatibility.
- `mobile`: exact canonical mobile match, with the existing Egyptian/international normalizer and Arabic/Persian digits. Invalid full numbers match nothing.
- `username`: lowercase literal prefix.
- `slug`: lowercase literal prefix.

Wildcard characters are escaped. No search mode accepts column names from client input. Tenant owners remain tenant-scoped; platform searches never link matching identities across workspaces.

Migration `2026_11_17_000014_index_global_directory_identifiers` adds non-unique `(mobile, tenant_id)` and `(username, tenant_id)` indexes to `users`, and `(slug, tenant_id)` to `student_profiles`. Existing tenant-first uniqueness/FKs remain unchanged. Identifier-first indexes support platform lookups; broad contains-name searches still require work proportional to matching/searchable records. No claim is made that every combined filter query always chooses an index.

## Student exam writes

Student start/save/submit transactions acquire shared locks on the existing tenant and assessment, then an exclusive lock on that student's profile, followed by its existing attempt row when applicable. Lock order is tenant → assessment → student → attempt. The consistent-read snapshot and fresh actor authorization occur after the student lock, so a waiting repeated start cannot reuse a snapshot from before its predecessor committed.

Different students can share the tenant/assessment gates. Repeated actions for the same student serialize on the existing profile; empty attempt-index ranges are not locked. Unique active-attempt/result constraints, revision conflicts, server deadlines, exact-decimal scoring, best-attempt selection and idempotent submission remain intact.

Staff grading, publication, closing, suspension, enrollment/account changes and scheduled expiry retain their existing exclusive tenant/assessment gates. They wait for ongoing student transactions and prevent later shared-gate transactions from authorizing against stale lifecycle state. Published questions and assignment snapshots remain immutable. No GET saves work.

This uses ordinary MySQL shared/exclusive locking semantics: [MySQL 8.4 locking reads](https://dev.mysql.com/doc/refman/8.4/en/innodb-locking-reads.html). Private data is not cached or put into browser storage.

## Verification and operating limits

`ScalabilityTest` covers bounded/paged workspace choices, pinned selection, scoped/normalized identifier searches, literal wildcards, invalid modes and identifier-index availability/EXPLAIN. Existing MySQL workflow suites cover tenant isolation, archival, grading and deadline invariants.

`scripts/verify-assessment-concurrency.php` requires the existing explicitly selected, disposable testing database. It checks repeated parallel starts/submissions; a second student starting while another profile and shared gates remain locked; and eight parallel domain start/save/submit cycles with exact results. The printed durations include domain work on the local test host, not HTTP throughput or production capacity. No supported teacher/student ceiling is inferred.

Before a large launch, test representative retained data volumes, HTTP concurrency, exam sizes, PHP workers, disk latency and the actual server configuration. The portable 128 MB MySQL buffer/50-connection local configuration remains deliberately unchanged. Redis, replicas, full-text services and additional databases have not been introduced.

### Recorded checks

- Production build, TypeScript, ESLint, Prettier and Pint passed. Two pre-existing Pint-only spacing failures in `routes/attendance.php` and `scripts/verify-task-concurrency.php` were formatted without behavior changes.
- Browser coverage: 14 distinct connected assessment, student, teacher and scaling cases were exercised. The first run completed with 13 passes and one test-selector failure (`Next` versus the existing `Next page` label). Both scaling cases passed on correction; a final two-case bilingual/responsive check also passed after making identifier inputs explicitly LTR. This was not a single all-green 14-case run. Mobile Arabic dark and desktop views were visually inspected.
- The existing guarded audit fixture helper passed with the new migration head, including both concurrency probes. Full historical rollback/rebuild was not rerun for this change; the fresh schema and latest index down/up were verified separately.
- A private logical backup was saved under ignored `.tools/local-setup/backups/` before applying only migration 000014 to the local `othtas` application database. Existing account hashes/auth versions were verified unchanged. The application returned HTTP 200 at the user's current `http://localhost:8020`. No production deployment or server-capacity tuning was performed.

- Fresh MySQL schema through migration 000014, with that index migration rolled down/up successfully in an owned disposable database.
- MySQL: 140 tests / 2,215 assertions passed. Laravel frontend/security: 22 tests / 406 assertions passed.
- Same-student parallel start/submission uniqueness and independent-student lock probe passed. Eight concurrent domain cycles produced eight exact final results with no active attempts left over; on this local run wall time was 1.06 seconds, median domain cycle 209 ms and slowest 272 ms. These figures are observations for this small synthetic run only.

Check commands: `npm run format:check`, `npm run types:check`, `npm run lint`, `npm run build`, `php vendor/bin/pint --test`, the configured PHPUnit `MySQL`/`Frontend` suites, and `playwright test assessments.spec.ts teacher-management.spec.ts student-management.spec.ts scalability.spec.ts`. `verify-schema.php` now removes the index-only migration before its disposable occupied-username rollback probe; the audit browser helper exercises known index migration objects directly rather than rolling back an unrelated latest workflow migration.
