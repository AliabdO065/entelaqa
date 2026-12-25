# Private student reports, instructor salary and lesson meetings

Implemented 2026-12-15. No new dependency, public registration, guardian account, video hosting or payment provider is introduced.

## Private reports

Authenticated paths: /{workspace}/resources/reports and /admin/tenants/{id}/resources/reports. The owner/admin sees the tenant's reports; assistants see reports for currently assigned students. Each student lists/downloads only their own non-archived reports. Policy checks supplement explicit tenant and current-responsibility queries, including downloads and candidate lookup. A transfer immediately revokes the previous assistant's access; the student's history remains.

The table displays student, title, report date and attachment. Existing encrypted guardian name/mobile are staff-only, reused from the student account and never serialized with values to students/public pages. There is no guardian login. Upload chooses one student; report delivery is not the shared learning-resource library. Archive/restore is confirmed and preserves files/history.

PDF/JPEG/PNG/WebP only, verified extension and MIME; max 5 MiB subject to the lower PHP limit. Private generated paths, sanitized download names, attachment-only octet-stream, nosniff, no-store/noindex. Total retained library plus report files share the 200 MiB tenant quota under a tenant lock, including archived files. No file content/name/title in audit metadata, no public storage symlink. Validation is not antivirus scanning.

## Instructor salary

Paths: /{workspace}/teachers/payroll and /admin/tenants/{id}/teachers/payroll. SalaryPolicy permits owner/admin management; an active assistant with an enabled team can only view their own calculator and monthly statement. The explicit tenant.payroll.* identity exception does not unlock team management or finance. Students are denied. Query DTOs never disclose student names, receipt IDs, financial request keys or other assistants' salary plans to the assistant.

The owner chooses an effective month and one method per teacher: monthly fixed (full amount, no automatic proration), completed lesson count times rate (lesson ends in the selected local month), or percentage of non-void actual receipts paid in the month for students currently assigned to that teacher at settlement. The calculator states the attribution rule explicitly. Transfers/late changes can alter an unfinalized estimate; final settlement preserves a source snapshot. Percentage uses receipt amounts, not promised fees or unpaid balances. Rate/money arithmetic uses exact integer cents, decimal columns and half-up percentage rounding. Currency remains EGP.

GET is read-only. Current-month values are estimates. Only a closed month can be settled and only after the owner confirms an actual full payment. A fresh quote hash detects intervening changes. Tenant locking, one teacher/month statement, unique request UUID and permanent unique session/receipt claims prevent duplicate payment/source counting, including transfers. Pay uses the existing authorized finance action in the same transaction, recording a salaries expense once. No bank transfer occurs. Already finalized plans cannot be retroactively changed. New arrangements can take effect in a later month. Sources are bounded at 10,000 per calculation; over-limit calculations fail explicitly instead of truncating.

Statements retain their original basis/rate/units/base/amount. General finance reversal is reflected as reversed; history and claimed sources remain reserved. There is no silent re-payment or recalculation after reversal. Partial payroll, advances, taxes, deductions, multi-currency and correction/reissue workflows are outside this increment. The ledger remains authoritative for cash/net totals.

## Meeting links

An optional HTTPS URL on a recurring rule is copied into each generated dated lesson. Individual lessons can override/clear it through the existing scoped session editor. URLs use encrypted casts and are hidden from automatic model serialization. Only authorized staff editors receive raw URLs. Students receive a relative join endpoint, never the provider URL in list props.

GET /sessions/{id}/join rechecks active identity, workspace, current teacher ownership or student enrollment plus non-withdrawn roster, scheduled status and URL validity before redirecting. Canceled/completed/missing links fail closed. Opening a link never records attendance. Meeting platforms may independently require login/waiting-room approval, and a participant can copy the external URL after redirect; this is not provider-side access revocation. No video is hosted here.

Visibility window (2026-12-24): the student dashboard and own `schedule` section list scheduled lessons until `ends_at`, not only before `starts_at`, so the join button stays available while a lesson is in progress. The schedule section is ordered by lesson start and carries the same relative `join_url` (never the provider URL). Eligibility and the join endpoint's checks are unchanged.

Mandatory links (2026-12-24, owner request): a new recurring rule requires a valid meeting URL, and a lesson saved with status `scheduled` requires one too (`required_if`). Cancelled or completed lessons may omit it, so older linkless lessons can still be closed. Rules created before this change are not backfilled; their newly generated lessons stay without a link until each lesson is edited.

## Additive schema

000023 adds nullable encrypted TEXT meeting_url on group_schedules/class_sessions. Existing links/data are not invented or backfilled. Rollback refuses non-null authored links.

000024 uses tenant-leading identities/FKs and restrictive history:

- student_reports: tenant/student composite FK; title(160), reported_on DATE, unique private path, filename(180), MIME(80), unsigned size, exactly one user/admin uploader, timestamps and deleted_at. Tenant/student/deleted/id index. Student guardian fields remain on student_profiles.
- instructor_salary_plans: tenant/teacher/instructor-role composite FK; effective_month DATE (day 1), basis enum-check, DECIMAL(12,2) rate (percentage <=100), unsigned revision, timestamps; unique tenant/teacher/effective_month and tenant/teacher/id.
- instructor_salary_statements: tenant/teacher FK, teacher-matching plan FK, month DATE (day 1), basis/rate/units/basis_amount/amount snapshots, tenant/finance-entry FK, UUID request key, timestamps. Unique tenant/teacher/month, tenant/finance_entry and tenant/request_key. Amount/basis DECIMAL(14,2), positive paid amount.
- instructor_salary_sources: tenant/statement composite FK, optional tenant/session and tenant/receipt FKs, exactly one source ID, DECIMAL(14,2) amount, timestamps; each tenant/session or tenant/receipt can be claimed once permanently.

Rollback refuses if any new table contains retained data. No destructive migration, account/credential reset or sample records in the application database. Apply normal migrations after reviewing the release; backups must include private report storage and the existing encryption key.

## Executed verification

Fresh MySQL 8.4 migrations and fictional seeding passed in an owned disposable schema; full MySQL suite: 236 tests / 3,774 assertions. Frontend PHP suite: 36 tests / 474 assertions. TypeScript, ESLint, Prettier and production builds passed. Browser coverage: 6 new UI fixture tests plus 8 existing account/sidebar tests; the first responsive pass exposed mobile table overflow, corrected to stacked cards. One subsequent desktop startup response was not an Inertia page; its dedicated rerun passed, followed by all 6 new cases passing together. Owner/student privacy and assistant salary writes are verified against MySQL separately; UI fixtures are not authorization tests. Desktop/mobile Arabic/light and English/dark screenshots were inspected. The maintained guide is edition 1.1 (26 pages, embedded fonts, 38 links, no detected document overflow). No remote deployment occurred.

The two additive migrations were then applied to the local othtas database only. Before/after hashes confirmed existing account identities/password hashes, students, groups, schedules and financial records were unchanged. No sample reports, salary arrangements, receipts or meeting links were inserted into application data.

### Team salary navigation (2026-12-16)

Owner workspace navigation begins Overview, Portfolio, Finance, Teaching team. Owner payroll is a shared in-page tab within Teaching team rather than a separate sidebar entry. The existing authorized payroll routes remain compatible and use Inertia navigation; assistants retain their own read-only salary entry and never receive team management navigation or permissions. No payroll calculation, write, visibility, schema or payment behavior changed.

2026-12-19 update supersedes the payroll-tab navigation above: salary arrangements are inside assistant editing, and the selected assistant's statement/payment screen stays reachable from that form. The private JSON editor projection is owner/admin-only; assistants retain the normal read-only Inertia salary view. See WORKSPACE_UX_AND_ACCESS.md.
