# Country selectors and tenant usernames

Implemented 2026-11-10. This extends tenant sign-in to mobile **or** username; it does not add public registration. Existing layouts, password rules, separate administrator guard, tenant resolution, Policies and first-password-change/session-version gates remain in effect.

## Phone entry

`PhoneInput` is reused by `FormField` whenever its type is `tel`, including login, student/guardian forms, workspace/public contacts and platform settings. A native keyboard-accessible country selector is separate from the national-number input. Egypt is the initial selection. Phone text and calling codes remain LTR in both page directions; labels, country names and errors follow the chosen Arabic/English locale.

The bound value sent to existing server validators remains a single international mobile string. Egyptian input accepts either `010…` or `10…`; Arabic/Persian digits normalize to ASCII. Pasting a full `+…` or `00…` number detects its code. Shared calling codes keep the selected matching territory or use metadata's main region. Empty optional numbers remain empty. An “Other international code” option supports non-geographical/otherwise unlisted prefixes and existing fictional `+999` test identities; it is not presented as an allocated country.

The locally bundled 245 territory/calling-code entries come from Google's libphonenumber metadata, with its Apache 2.0 license and source notice retained. Only simple `0`/`06` national trunk prefixes and the standard 11-digit North American `1` prefix are normalized by the control; significant Italian leading zeroes are preserved. This is a lightweight input helper, not a full international numbering-plan validator or proof of phone ownership. The server's existing `PhoneNumber` syntax/Egypt validation remains authoritative. No runtime network service, flag image host, new npm/Composer dependency or client persistence was added.

## Username schema and migration

`2026_11_10_000013_add_tenant_usernames.php` changes only `users`:

| Item | Contract |
| --- | --- |
| `username` | Non-null `VARCHAR(32)`, ASCII, `ascii_bin` collation |
| Unique index | `users_tenant_id_username_unique` on `(tenant_id, username)`, including soft-deleted rows |
| CHECK | `users_username_format`: 3–32 lowercase ASCII letters/digits/`.`/`_`/`-`, beginning with a letter |
| Backfill | Existing owners receive `teacher-{userId}`; students receive `student-{userId}`, including archived accounts |
| New account default | Independent random `teacher-…` or `student-…` username if no explicit value is supplied |

The migration first adds a nullable column/index, backfills in chunks, then makes it non-null and adds the format CHECK. It does not alter hashes, phones, roles, tenant IDs, authentication versions, existing timestamps, profiles or slugs. Rollback removes only this feature's column/index/CHECK; reverting removes username sign-in identifiers and requires the matching application rollback.

The username namespace is shared by owners/students within one tenant. Other tenants may independently use the same value with different passwords. Archived accounts retain their current usernames. A staff rename replaces the identifier, without an alias or profile-URL change; the old username stops authenticating. Historical slug reservations remain separate and unchanged. No username table or automatic link between tenant identities is introduced. `platform_admins` has no username column and keeps mobile-only login.

## Authentication and throttling

`POST /{teacherSlug}/login` accepts one of:

```text
login_method=mobile, mobile=<number>, password=<secret>
login_method=username, username=<name>, password=<secret>
```

Omitting `login_method` defaults to mobile for compatibility. Supplying the other identity field as well is prohibited. Username input is trimmed/lowercased and syntax-validated before the existing active-tenant query. No global account lookup, OR-based cross-tenant lookup, role selection or account-existence response is added. Invalid credentials/unavailable accounts receive the same translated generic failure for the chosen field.

Known accounts share one failed-login rate bucket across mobile/username and case variants, keyed by guard, trusted tenant, account ID and request IP. Unknown identifiers use a hashed guard/tenant/field/normalized-input/IP bucket. The independently shared named IP limiter remains unchanged. Session regeneration, CSRF, guard separation, active/archived checks and mandatory password change apply equally to both methods. Administrator requests cannot opt into username mode.

## Provisioning, updates and privacy

- Authorized admins optionally set an owner's username in the existing workspace form. Owners cannot change their own credential fields through branding/settings.
- Authorized tenant staff optionally set student usernames on creation/edit. Students cannot assign or change their own username/role/tenant through profile/password endpoints.
- Empty creation values generate a username automatically; an omitted/empty edit retains the current value. Changing a username increments `auth_version` and clears the remember token, revoking previous sessions without changing the password.
- Student CSV adds optional `username`, canonicalizes case before duplicate detection, validates both file/DB uniqueness and revalidates inside the existing locked confirmation transaction. Missing usernames are generated independently. No existing identity is overwritten.
- Private one-time credential JSON includes the new username beside the newly generated password/mobile/login URL. Private staff directories can search usernames, and account/settings views display the authorized person's username. No password is added to Inertia props, storage, history, logs or sharing URLs.
- Public teacher/profile/login branding allowlists do not expose account usernames. Student DTOs remain scoped to the authorized own profile; guardian/staff fields retain their existing restrictions.

## Verification and local upgrade

`UsernameLoginTest` covers both tenant roles, case normalization, independent duplicate names across workspaces, legacy phone login, admin rejection, mixed-identifier/role injection, shared throttling, disabled/archived accounts, uniqueness, staff creation/rename, session-version revocation, self/cross-tenant denial, public allowlists and CSV explicit/generated names.

The owned disposable MySQL verification exercises fresh migration/seed, complete rollback/rebuild, plus a populated-table username rollback/re-upgrade that compares every existing account field except the new identifier. `phone-usernames.spec.ts` covers real username sign-in, protected student access, staff creation with a separate country selector, and a country/paste/empty-field matrix using explicitly stubbed inquiry transport. Existing public/student/workspace browser cases exercise the connected forms. No transport stub is evidence of real contact storage.

Local application migration 000013 was applied separately after its isolated migration/backfill checks. Before/after comparisons verified all existing user/admin attributes and credentials unchanged. Existing owners are `teacher-1` (`physics-studio`) and `teacher-2` (`test-studio`); the existing test student is `student-3` (`test-studio`). Other pending migrations were not applied by this feature-specific command. See the recorded final checks below for completed results; physical camera/hosting gates from the final audit remain separate.

### Recorded results, 2026-11-10

- MySQL 8.4.13: all 13 migrations fresh/seed/full rollback/rebuild passed. The occupied-table username upgrade preserved all original columns and credentials.
- Final clean-fixture MySQL suite: **136 tests / 2,063 assertions passed**, including the ten new username cases. Database-free suite in its own normal environment: **22 tests / 406 assertions passed**.
- Browser: **23 distinct cases passed across runs**. Initial 19-case run passed 17; two test-selector assumptions were corrected for the added country combobox/username mode and the two-case rerun passed. Four further connected marketing/inbox/settings cases passed against the real disposable DB. Country-format transport cases are explicitly stubbed; actual contact persistence is covered by the connected cases.
- Arabic/English, light/dark, 320/390/768/1440 responsive checks passed. Contact-card bounds and submit visibility were checked before helper scrolling. Arabic dark mobile and English light desktop screenshots were inspected. A 320px intrinsic grid overflow found during development was fixed using explicit single-column/min-width sizing.
- Prettier, ESLint with zero warnings, Vue/TypeScript, Pint and production build passed. No package/lockfile change or new runtime service was needed.
- The initial-workspace console credential view also displays its generated username; the four bootstrap regression tests passed after that presentation update. Temporary browser servers, the owned disposable database and temporary verification helpers were removed. The actual application remains on port 8001 with its original records/passwords and the new identifier column.

Verification setup corrections: the first new owner-settings test used POST instead of the existing PATCH route. Another suite run overlapped browser fixture preparation, causing bootstrap slug conflicts; browser verification and clean-fixture backend verification were subsequently separated. A database-free suite invocation with `RUN_MYSQL_SCHEMA_TESTS=1` disabled its presentation mocks, so it was rerun in its normal environment. These initial runs are not reported as uninterrupted passing suites. No application records/passwords were reset during verification.

## Optional tenant mobiles (2026-12-24)

At the owner's request, a mobile is optional for every tenant account (owner, delegate, instructor and student), in forms and in CSV import (`name_ar` is the only required CSV header). Migration 000027 makes `users.mobile` nullable. The format CHECK and the `(tenant_id, mobile)` unique key are unchanged: they still apply to every number that is entered, and accounts without one coexist. Every account keeps its required, per-tenant, generated or chosen username, so it can always sign in by username. Credential cards hide an empty mobile, and the WhatsApp share opens without a recipient. Platform administrators are unchanged and remain mobile-only. Rollback refuses while any account has no mobile.
