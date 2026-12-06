# Outstanding issues

Audited 2026-11-09. This is the remaining release/operations register, not a claim of active exploitation. Resolved findings are in FINAL_AUDIT_REPORT. Never treat local development settings as a ready production environment.

## CRITICAL

No unresolved confirmed critical code finding after the tested fixes. External hosting exposure has not been assessed because no target hosting access/domain was supplied. This is a limited code/local QA conclusion, not a penetration-test certification.

## HIGH

No unresolved confirmed high-severity code finding after the tested fixes. A target deployment must still satisfy every security/operations gate below before accepting real learners.

## MEDIUM

| Issue / impact | Affected area | Required action | Blocks launch? |
| --- | --- | --- | --- |
| Hosting production configuration unverified. Current workstation uses local HTTP/debug/demo settings and retains operator bootstrap configuration. | `.env` deployment secrets, config/session.php, web server, CheckProduction | Configure production/HTTPS/debug off, least-privilege DB, remove bootstrap plaintext after provisioning, disable demos, rebuild caches; run preflight and HTTP denial/cookie/CSP tests on target. Do not print or commit secret values. | Yes, deployment gate |
| Actual cron execution unverified; abandoned attempts depend on scheduled finalization. Write deadlines remain enforced. | routes/console.php, hosting cron/cache locks | Configure `schedule:run`, observe expiry/failure monitoring on actual hosting. | Yes |
| Real backup encryption/off-host retrieval, media consistency and recovery objectives are not established. Local fictional logical restore does not certify disaster recovery. | private storage, DB, APP_KEY escrow, BACKUP_AND_RECOVERY | Approve retention/RPO/RTO, encrypted destination and access; rehearse a full production-like DB/media/key restore before launch. | Yes |
| Real HTTPS camera/paper scanning and target-device behavior unverified. Local QR decoding and permission/manual fallback are covered. | AttendanceScanner, HTTPS/proxy configuration | Test supported phones/cameras on the intended domain, printed cards and physical identity confirmation. Manual entry remains available. | Yes for QR rollout |
| Retention/consent and expected peak exam concurrency need owner decisions. Tenant-wide locks intentionally serialize mutations. | PRODUCT_SPEC, domain actions, operational policy | Approve minimum PII/retention/access process and representative concurrent exam load/latency targets. No destructive cleanup policy is inferred. | Yes before real learner onboarding |
| No version-control repository/release process exists in this workspace. | repository/release pipeline | Establish an owner-controlled repository, preserve current work, review/include lockfiles and exclude all ignored secrets/runtime/test data. | Yes for a reproducible hosted release |
| Migration 000012 is intentionally not applied to the existing local application DB during this no-deployment audit. Feed queries still function; the ordering index is needed for the reviewed release. | new activity-log index | Back up and apply normal migration with reviewed credentials/window; test the real table's DDL time and preflight metadata. Never refresh application data. | Yes before deploying this release |

## LOW

| Issue / impact | Affected area | Recommended action | Blocks launch? |
| --- | --- | --- | --- |
| Cold public JS exceeds the proposed 100 KiB engineering target (about 142.6 KiB home and 141.9 KiB teacher in the measured build). | shared Vue/Inertia runtime/dictionaries/public route imports | Consider safe dictionary/route splitting after profiling. Keep the owner-approved Vue design; measure mobile Web Vitals on actual hosting. Private JS/CSS/fonts remain within their proposed budgets. | No by itself; target-host performance validation remains required |
| Optional SMTP not configured/delivered externally during QA. Leads save independently. | config/inquiries.php, config/mail.php | Keep off or test an operator-controlled mailbox after explicit configuration. Never email passwords or lead bodies. | Only if notifications are enabled for launch |
| Automated keyboard/overflow checks and screenshots do not constitute a full WCAG audit or real-device zoom/assistive-tech certification. | approved layouts/branding/content | Complete manual 200% zoom, contrast, screen-reader and target-device review with real content. | Resolve material accessibility defects before launch |

There are no payments, video hosting, chat or public signup gaps: these are expressly outside V1. Published assessments are closed/archived or revised as new drafts; returning a used paper to an editable draft is intentionally unsupported. Legacy task-submission tables are not evidence that an additional text-submission workflow belongs to the current approved task milestone.
