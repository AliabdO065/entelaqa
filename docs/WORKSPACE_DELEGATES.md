# Additional full-permission workspace manager

Implemented 2026-12-22. The release includes migration 000026; verify its completion during deployment before enabling additional manager accounts.

The platform administrator can create one additional full-permission account per workspace from Admin > Teachers > Edit > Additional workspace manager. Only the platform guard can list, create, edit, suspend, reactivate, archive or reset these accounts. Owners, delegates and instructors cannot create delegates or change the platform-controlled team/community flags.

Both credentials authenticate independently at the existing workspace login. The delegated account has the same owner-role module permissions, including workspace finances, student management, educational data, assistant accounts/payroll, inquiries, enabled community and the canonical shared owner portfolio. Platform administration, platform finances, workspace lifecycle and platform-only settings remain unavailable just as for the primary owner. Public contact details and portfolio identity remain those of the workspace; account creation publishes nothing.

## Identity and schema

Migration 000026 adds a protected workspace_delegate flag and a generated unique delegate_tenant_key. It adjusts only the generated owner_tenant_key expression to keep uniqueness for the canonical, non-delegated owner. Both indexes enforce one unarchived primary and one unarchived delegate independently. A CHECK forbids delegation on student/instructor roles. Existing users default false; no accounts are created, modified, promoted or enabled by the migration. Down refuses while any delegated identity exists, including archived identities. Historical actor FKs and role constraints retain their existing owner value; actor IDs are never substituted.

Tenant::owner() always selects the canonical primary, including for branding, provisioning, public portfolio, financial lifecycle and teacher sorting. Default educational assignment also selects that canonical owner. Delegate accounting and educational mutations retain the actual authenticated user as actor. Portfolio reads/saves/images resolve the canonical owner as portfolio subject while authorizing the actual actor, preserving tenant locks, revisions, publication gates and audit identity. Student self-portfolio rules remain unchanged.

## Lifecycle and credentials

Create/reset returns a generated password once via private no-store JSON only, never Inertia props/flash/history. The existing centralized password generator and first-login password-change requirement apply. Reset requires the platform administrator's current password. All changes lock the tenant and administrator, refresh admin status/auth version and reauthorize; member ID is queried within the tenant and restricted to delegated owner-role identities. Expected auth_version detects stale edits. Updates, suspension, reactivation, archive and reset invalidate delegate sessions only. Primary credentials, publication, finances and teaching assignments are not implicitly altered. Archive is not a purge. Existing memberships/history are retained, and another delegate can subsequently be created without reusing reserved usernames/phones.

The interface shows full-permission confirmation, bilingual fields with optional English, icon actions with accessible labels, explicit lifecycle confirmation, masked/revealable temporary passwords and copy. Secrets clear on unmount and after subsequent operations; requests pending when the dialog closes do not restore credentials in the UI.

## Verification

Tests/Database/WorkspaceDelegateTest.php covers admin-only creation, one-shot credentials, role injection denial, identical module access, other-tenant denial, canonical portfolio sharing/revisions/audit, stale sessions and operations, wrong-account and wrong-tenant IDs, current-admin-password resets, primary-owner uniqueness and non-owner delegate constraints. Run on an owned disposable prefixed MySQL schema; never reset application or production databases.

Migration is additive to identity data but changes a stored generated expression; allow for ALTER TABLE metadata locking/rebuild on hosting. Review pending migrations before upload. The owner-authorized automatic deployment runs normal migrate --force; no fresh/reset, destructive purge or database backup is part of this task.

Validation completed 2026-12-22: occupied MySQL 8.4 upgrade preserved every pre-existing user field and credential; 250 database tests / 3,939 assertions passed, including 9 new manager tests / 100 assertions. TypeScript, focused ESLint, Pint, Prettier and production build passed. Browser create/edit, masked one-time credentials and 1440/390/320px layouts passed with no browser errors. Local application migrations 000025/000026 completed with account fields and educational/financial counts preserved and no accounts created. Updated Arabic guide 1.3 rendered to 27 pages with embedded font and validated layout. Production hosting was not changed or deployed during this feature task.

Login compatibility fix (2026-12-22): password managers can update visible inputs without Vue input events. PublicLogin now synchronizes the visible username/password before submitting or toggling password visibility. Completion explicitly clears the DOM, reactive password and form defaults, including successful same-page responses. Two browser regressions cover masked/revealed autofill and no credential persistence; a real fictional manager login reached mandatory password change. Password rules, tenant resolution, guards and rate limits are unchanged.
