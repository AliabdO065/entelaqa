# Finance roadmap

The basic feature below was subsequently authorized and implemented on 2026-12-03, with per-student monthly/per-lesson/course arrangements, real receipts, expenses, net cash, corrections and an independent platform ledger. **[FINANCE.md](FINANCE.md) is the current implementation/security contract.** CSV exports, multi-currency, payment gateways, notifications, accrual accounting and student-facing balances remain future work. The original proposal below is historical and does not describe the current delivery status.

## Original proposal

Requested during the directory design review, 2026-12-03. Inspection found no income/expense ledger, student fee balances or profit report in the current schema, routes or models. Existing educational statistics are not financial reports. No financial tables, amounts, balances or payment flows were added during the UI work.

## Useful first release

- Teacher workspace: record money actually received, optionally attributed to a student/group and fee period; record expenses with category, date and note. Show received income, expenses, cash surplus and outstanding student dues separately, with date filters and CSV export.
- Platform administrator: a separate platform ledger for receipts from teachers/other platform sources and platform operating costs. Keep platform totals distinct from teacher workspace finances; opening a tenant finance view must use explicit authorized tenant context.
- Outstanding fees require explicit charges and allocations of receipts. Enrollment alone must never fabricate a charge, receipt or income. Attendance and exam marks never imply payment.

## Accounting definitions and data boundaries

The initial report should be labelled cash surplus: received amounts minus paid expenses. This is not accrual profit, tax accounting or an automatic bank reconciliation. Expected income and outstanding dues are separate from money collected. Agree treatment of discounts, partial payments, refunds, opening balances and reporting periods before calling a report net profit. Currency must be explicit, default EGP; never add different currencies without a defined conversion policy.

Use DECIMAL amounts or integer minor units with exact arithmetic, never floating point. Tenant finance records require non-null tenant_id and tenant-aware foreign keys; platform records belong to separate global tables. Students may only see their own explicitly released balances/receipts, if that portal feature is authorized. Teachers cannot access other tenants or platform finances.

Validated Form Requests, Policies, route-resolved context, transactions, idempotent receipts, locked/revisioned edits and redacted audit are required. Posted entries should be corrected by audited reversals rather than silently deleted; preserve student history on archive. Do not store card/bank secrets or copy student contacts into accounting notes. No online payments, gateway, subscription billing, tax certification or extra infrastructure is implied by this proposal.

Before implementation, extend DATABASE_PLAN and ROUTES_AND_PERMISSIONS with the concrete charge/receipt/allocation/expense schema and platform counterpart, then test duplicates, reversals, partial payments, exact totals and tenant/admin/student separation against disposable MySQL. Build on the existing bilingual dialogs, filters, responsive tables and CSV controls.
