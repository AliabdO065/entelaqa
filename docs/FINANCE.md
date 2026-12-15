# Student fees, receipts and expenses

Search stability, 2026-12-03: Arabic name searches no longer bind Unicode patterns to ASCII usernames. Shared literal-search safeguards and MySQL regression coverage are documented in [SEARCH_STABILITY.md](SEARCH_STABILITY.md). Monetary calculations and tenant boundaries are unchanged.

Authorized and implemented 2026-12-03. This is a simple financial tracking extension, not an online payment gateway, bank integration or public checkout. Existing learning data and independent tenant/admin identities are preserved. No initial amounts, paid states or fake financial records are inferred from enrollment or seeded into the application.

## Teacher experience

Open **Finances / الماليات** from the workspace sidebar. Choose an amount and arrangement for each student, or apply one arrangement to selected students on the current page. Monthly is the initial form selection; the teacher can mix monthly, per lesson and full course arrangements across students. Amounts and optional descriptions do not require an English translation. Unconfigured students are explicitly distinguished from unpaid students.

- **Monthly:** one full fee per calendar month, including the initial month; no automatic proration. The first due date is the later of the start date and the month's first day. Replacing the arrangement preserves already generated monthly charges; the new amount applies to future ungenerated months. Use an audited charge correction to change an existing due.
- **Per lesson:** a charge for an actual non-cancelled lesson with a recorded Present or Late attendance row for that student in that tenant. Absent, Excused, future/unmarked lessons and community RSVPs never create charges. Dates use the workspace timezone and stored UTC session instants. Correcting attendance or cancelling a lesson does not silently erase a financial snapshot: staff explicitly correct the charge when appropriate.
- **Full course:** one charge per explicitly confirmed course arrangement. Reopening and saving a new course creates a new course charge, explained in the form; duplicate retries do not. Use a charge correction to fix an existing course price.

Only one current arrangement exists per student. Replacement is a new historical plan, not an in-place rewrite. Existing arrangements may be replaced from today; initial setup may explicitly backdate at most 24 months. Current plan IDs are checked optimistically, including selected-student batches, to reject stale changes. The current arrangement amount and historical charge amounts can differ intentionally.

**Stop arrangement** stops future billing without archiving the account. Existing dues/receipts remain payable and reviewable. Student deactivation/archiving, tenant suspension/archiving and owner deactivation close current arrangements under the existing tenant transaction. Reactivation does not silently restart billing; the teacher chooses a new arrangement. Closing uses both a civil date and exact UTC timestamp, so future lessons on the same day are excluded.

Opening an authorized active tenant finance screen starts a CSRF-protected POST calculation, then reloads its real data. GETs themselves never create fees or payments. Changing arrangements also recalculates. The manual calculation button remains available and `finance:accrue` runs hourly through Laravel's existing scheduler. Each batch visits at most 100 plans and creates at most 200 new charges, returning a resumable cursor. Calculation is idempotent, not evidence that money was paid.

**Record payment** defaults to the displayed outstanding amount and permits a smaller partial payment. The server recalculates eligible fees, caps receipts at the amount due on the payment date, and allocates money to oldest dues first. No overpayment/prepayment balance is fabricated. There is no retrieval of cash/bank events: the authorized operator records an actual receipt once. Fees with no receipt remain unpaid. Partial/full states and totals update from the database.

Expenses have amount, payment date, category and description: rent/classroom, transport, materials, assistants/salaries, hosting, marketing, utilities or other. No file uploads, external services, currency conversion or chart package are involved.

## Reports and corrections

All amounts are EGP, stored as DECIMAL(12,2); write validation allows positive amounts up to 99,999,999.99 with two decimal places. Corrections may set a charge to zero but never below applied, non-cancelled receipts. Arithmetic uses exact integer hundredths and SQL decimal sums; the browser formats exact decimal strings with BigInt for the whole part. Arabic/Persian numeric input is normalized server-side.

The selected report month controls:

- Fees/allocated payments/outstanding: charges due through that month's end, with allocations whose receipts were paid by that end. Earlier outstanding dues carry forward.
- Cash received and expenses: actual non-cancelled entries with payment dates inside that month.
- Net cash: money received minus expenses paid inside that month; outstanding/expected fees are not income.

Reports reflect subsequent corrections; they are not locked accounting statements. Student balances are paginated by 20, ledger entries and private charge details by 15. Aggregates are SQL queries and relationship/name loading is bounded independently of row count. Search is escaped literal name/username matching; paid/unpaid/partial/unconfigured filters are server-side.

Cancelling an entry requires confirmation/reason and retains the original amount, allocations and history. Its allocations are excluded from paid totals. This does not transfer/refund real money. Charge corrections use revision checks and preserve previous/new amounts plus an encrypted reason in the private audit. Descriptions and entry cancellation reasons are encrypted at rest. No DELETE finance endpoint exists; populated finance history blocks migration rollback.

## Platform administration

`/admin/finance` is an independent platform income/expense ledger, using the separate administrator provider/table. It does not add teacher student receipts to platform income. The admin chooses an explicit workspace through the teacher directory/management finance link to view `/admin/tenants/{id}/finance`. The admin never signs into the teacher guard. Archived/suspended tenant history can be inspected by an authorized admin but cannot be mutated. Students have no finance permissions or financial props.

## Schema — migration 2026_12_03_000018

Every tenant-owned table has id, non-null tenant_id, timestamps, `(tenant_id,id)` uniqueness and a restrictive tenants FK. Existing educational/account rows are not rewritten.

| Table | Additional columns and boundaries |
| --- | --- |
| student_fee_plans | student_profile_id with composite student FK; kind monthly/session/course; amount DECIMAL; starts_on, nullable ended_on/ended_at; optional label; request_key UUID/request_hash; stored active_student_key. Unique current student per tenant and request per tenant/student; indexed batch key and student/start date. Kind is included in the parent composite reference key. |
| student_fee_charges | student_profile_id, student_fee_plan_id, matching kind with composite tenant/plan/student/type FK; optional class_session_id with tenant/session FK; permanent source_key; due_on, amount, revision. Unique tenant/student/source and tenant/student/session; indexed tenant/due/student and tenant/student/due/id. Monthly source keys are independent of replacement plan IDs; course sources include plan ID. |
| finance_entries | optional student_profile_id with tenant/student FK; kind receipt/expense; amount, paid_on, category; encrypted description; request_key/hash; nullable voided_at/encrypted void_reason; exactly one owner-user or platform-admin creator. Receipt shape requires a student and student_fee category; expense shape forbids a student. Unique tenant/request; reporting and tenant/id/student keys. Owner creator FKs include tenant and owner role. |
| finance_allocations | student_profile_id, finance_entry_id, student_fee_charge_id, positive amount. Composite FKs on tenant/parent/student enforce a matching receipt and charge. One allocation per receipt/charge, indexed by tenant/student/charge and tenant/charge. Allocation sums are enforced by locked transactional domain writes. |
| platform_finance_entries | Global id/timestamps, kind, amount, paid_on, category, encrypted description/cancellation reason, request_key/hash, voided_at and restrictive created_by_admin_id FK. No tenant_id or student linkage. Globally unique request UUID and payment-date reporting index. |

Database CHECKs enforce non-negative/positive amounts, allowed kinds/categories, date/end-field shapes and entry/creator shapes. All historical parent FKs restrict deletion. Models expose focused relationships and fictional factories; no production financial sample seeder is added.

## Authorization, locking and idempotency

`FinancePolicy` authorizes every read/write. Requests resolve tenant from the trusted route, never tenant_id input. Form Requests prohibit submitted actor/role/tenant identity. All mutations refresh actors and recheck authorization inside tenant-locked transactions; platform operations lock the current admin. Nested IDs are looked up inside the resolved tenant and return 404 for foreign rows. Mutations use numeric actor/guard/tenant/route-template rate buckets; sync has its own bounded bucket. Named login/public throttles remain unchanged.

Payment/setup request UUIDs bind canonical payload hashes, scoped to the tenant (or global platform ledger). Retrying the same operation cannot duplicate a course charge/receipt. Different payloads using the same key are rejected. Tenant locks serialize accrual, allocation, corrections and lifecycle changes. Duplicate-key races retry a fresh transaction; competing full receipts cannot exceed remaining dues. Allocation/student/type composites and permanent source uniqueness remain a database backstop. Financial notes, keys, account contacts and hashes never enter student/public props, URLs or logs. Existing private/no-store/noindex headers, encrypted Inertia history and disabled DevTools recording remain intact.

## Routes

These suffixes sit under `/{teacherSlug}`, `/admin/tenants/{adminTenant}` and `/admin`; only the global admin ledger uses the last prefix.

| Method / suffix | Action |
| --- | --- |
| GET finance | Authorized paginated report; no mutation. |
| GET finance/students/{id}/charges | Staff-only private, paginated charge details; tenant required. |
| POST finance/plan | Confirmed initial/replacement student arrangements; tenant required. |
| POST finance/receipt | Actual receipt; student required for tenant, prohibited for platform. |
| POST finance/expense | Categorized actual expense. |
| POST finance/stop | Confirmed current-plan stop; tenant/student/current plan required. |
| POST finance/sync | Bounded idempotent accrual; tenant required. |
| POST finance/{id}/void | Cancel a scoped ledger entry with reason. |
| POST finance/{id}/adjust | Revisioned charge correction; tenant required. |

CSV exports, bank/payment integrations, multi-currency, reminders, tax documents and student-facing balances remain outside this increment. See DEPLOYMENT for scheduler setup and the executed verification notes below.

## Executed verification, 2026-12-03

- Fresh MySQL schema migration and finance down/up were verified on an owned disposable database; the final financial schema was rebuilt there before tests. Populated-history rollback refusal is covered by a feature test.
- Full MySQL suite: 189 tests / 3,013 assertions passed, including 19 finance tests for three arrangement types, monthly/course uniqueness, present/late lesson eligibility, exact partial/full receipts, FIFO allocations, historical cash dates, expense/net totals, encrypted notes, voids, revisions/current-plan conflicts, lifecycle pause/restore, platform separation, tenant/role attacks, database constraints, factories and bounded queries.
- Frontend PHP: 22 tests / 410 assertions passed. Playwright finance.spec.ts: 1 test passed with actual owned-database fees, receipts, expenses and correction history.
- Independent PHP processes verified competing full receipts, same-request receipt replay and stale concurrent course setup.
- Chrome exercised monthly/course setup, partial/full receipts, expense categorization/exact net, nested charge correction, entry reversal and independent platform income; 390/768/1440px in both languages/appearances were checked and mobile/desktop screenshots inspected.
- Formatting, Pint, ESLint, Vue/TypeScript and production build passed. No dependencies or lockfiles were changed.
- The local application received only migration 000018. In-memory signatures confirmed existing tenant/student identities, password hashes, session versions and photo paths unchanged. No financial sample records were inserted in application tables. finance:accrue ran successfully locally. Owned QA data is isolated and removed after verification. Remote deployment/cron installation is not implied.

## Reports, own salary and meetings (2026-12-15)

See [ACADEMY_REPORTS_SALARIES_MEETINGS.md](ACADEMY_REPORTS_SALARIES_MEETINGS.md) for the additive schema, private reports/guardian boundaries, optional encrypted lesson links and owner-managed salary calculation/confirmed cash recording. An assistant can view only their own salary through the dedicated payroll path; general finance/team access remains denied. This supersedes historical exclusions only for these explicitly implemented modules.
