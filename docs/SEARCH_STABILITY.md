# Arabic search and ASCII identifier stability

Fixed 2026-12-03 after an actual finance search for an Arabic student name raised MySQL error 3988. Names use utf8mb4 while canonical usernames, mobiles and slugs intentionally use ascii_bin. Binding an Arabic pattern to an ASCII comparison inside an OR can fail even when another name branch would match.

`DirectorySearch::text` groups escaped literal contains comparisons on server-owned Unicode name columns, and includes ASCII identifier columns only when the search text is representable as ASCII. Non-ASCII text cannot match the permitted stored identifier alphabet anyway. No indexed identifier column is CAST/CONVERTed, no schema/connection collation is changed, and no character is silently discarded from names.

Finance retains its existing name/username search, archived-account behavior, exact decimal summaries, status filters and paginated tenant boundaries. The same safe grouping is used in student/teacher directories, admin workspace choices, attendance roster search, exam candidates, group enrollment candidates and inquiry inboxes. Explicit username/slug modes return no matches for non-ASCII input; exact phone mode keeps its existing Egypt/international/Arabic-digit normalization. Literal %, _ and backslash handling remains escaped. Column choices never come from request input.

## Verification

- MySQL: **209 tests / 3,334 assertions passed** on an owned complete disposable schema retaining the actual FK/CHECK definitions with fictional seeding; database dropped afterward. New coverage reproduces Arabic finance search with partial payments and identical names across tenants, English/username matching, empty Unicode/emoji/wildcard searches, directory identifier modes, platform workspace lookup, exam/group candidates, attendance and inquiries.
- Frontend HTTP: **27 tests / 432 assertions passed**. Actual application finance report read-only queries for the reported Arabic name and English text returned one match; emoji and literal wildcard terms returned zero without errors. No application student/fee/payment/credential rows were changed for verification.
- Existing Policies, route tenant context, identifier indexes, rate limits and redacted QueryException logging remain intact. No migration, dependency, permission or workflow change is required.
