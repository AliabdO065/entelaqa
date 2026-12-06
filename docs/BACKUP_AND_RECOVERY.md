# Backup and recovery

No production backup, restore or destructive operation was performed during the audit. The local rehearsal uses only fictional records in owned verification databases. Production recovery still needs an operator-approved retention policy, encrypted off-host destination and restore rehearsal on the target infrastructure.

## What must be recoverable together

- One consistent MySQL database, including permanent slug reservations, cards, recipients, attempts/answers/final results, progress/correction history, leads/settings and migration metadata.
- `storage/app/private`: student photos, teacher avatars and public platform images stored privately. Preserve directory structure and access controls.
- The matching application release and lockfiles/build, plus protected environment configuration and `APP_KEY`. Keep key escrow separately access-controlled; losing the key makes encrypted guardian/notes data unreadable.
- Evidence of the backup time, release ID, database version, checksums and successful restore verification. Do not include learner PII in backup job logs.

Sessions and disposable caches are runtime state, not educational records. Recovery should invalidate existing sessions rather than restoring browser access silently. Logs are sensitive operational data; their retention/access is separate from educational history. CSV imports retain no application-owned upload inventories.

## Backup procedure

1. Agree recovery point/time objectives, backup frequency/retention, authorized operators and destination. They are not fixed by this code audit. Back up before every release/schema change as well as on the approved schedule.
2. Create a private temporary workspace outside the document root, owned by the backup operator. Put database credentials in an owner-readable temporary MySQL option file or the host's secret mechanism; never use command-line passwords, public URLs or committed files. Remove temporary credentials after the job.
3. For a consistent DB/media recovery point, use a brief application maintenance/write-quiescence window or an equivalent proven storage snapshot strategy. Drain in-flight writes. A SQL snapshot alone does not make concurrent image replacements consistent.
4. Dump the selected application database with `mysqldump --single-transaction --quick --no-tablespaces --set-gtid-purged=OFF --routines --triggers --events`, using the approved MySQL 8.4 client and option-file authentication. Do not use shell interpolation with secrets. Current tables use InnoDB. Verify exit status, nonempty output and schema/data completeness; do not log SQL contents.
5. Copy the matching private media/configuration manifest, encrypt the archive with an operator-controlled authenticated encryption/backup tool, verify checksums, and send it to the approved off-host destination. Keep encryption credentials separately. No new mandatory backup service/package is added by the app.
6. Record only time/release/checksum/byte count/success, resume service, and remove plaintext temporary dumps with the approved filesystem procedure. Retain encrypted copies according to the agreed policy and test retrieval.

Avoid packaging `.tools/mysql-local-data` as a portable SQL backup: these are this workstation's persistent live database files, not an interchangeable or disposable test directory. Never delete/reinitialize them to repair a connection.

## Restore and validation

1. Identify the incident, stop new writes, preserve the current database/media and logs for investigation, and select an approved recovery point. Never overwrite the only copy while investigating.
2. Restore into a **new isolated database and private storage directory** first, with matching PHP/MySQL/application release and the original protected key. Never test a restore over the running application database.
3. Restore all tables/data/constraints with a compatible MySQL client. MySQL logical dumps may temporarily manage FK checks while loading; confirm all constraints exist afterward, compare row counts/checksums and inspect any dump/client warnings. Verify tenant IDs and composite references, slug reservations, role boundaries, one active card, attendance uniqueness/history, attempt/final result invariants and encrypted fields.
4. Run safe application smoke checks against the restored copy: admin/teacher/student access, scoped reads, sample released grades, task history, private photos and QR navigation. Any restored credential test must be authorized; never reveal existing plaintext passwords.
5. Reconcile any post-backup educational work with the incident owner. Decide the cutover/recovery point explicitly; a restore is not a silent way to discard recent submissions.
6. After explicit cutover approval, switch the deployment to the validated restored database/media/release, invalidate runtime sessions/cache, verify account versions/credentials, resume scheduler and monitor. Rotate compromised secrets through a deliberate plan; do not casually replace APP_KEY.

## Code/schema rollback

Prefer a forward fix and backward-compatible schema additions. Keep the previous release available. Do not run `migrate:rollback` indiscriminately: attendance/task history and repeated-attempt migrations intentionally refuse destructive downgrades; settings column removal can lose content. Migration `000012` is index-only and can be reverted independently after reviewing query impact. Reverting code does not restore data or reverse writes. A full data restore requires the procedure above and operator approval.

## Reproducible fictional rehearsal

`scripts/verify-backup-restore.php` accepts SCHEMA_TEST_DATABASE matching the disposable prefix, explicit SCHEMA_TEST_HOST/PORT/USER/PASSWORD, MYSQLDUMP_BINARY and MYSQL_BINARY. It never reads application connection configuration, creates a unique destination without claiming an existing database, performs dump/import, compares every table's row count and integrity-constraint counts, then drops only its own destination and removes its private temporary option file/dump. Run without concurrent fixture writes. It does not test off-host encryption, real production data, media snapshot consistency, disaster cutover or an RPO/RTO SLA.
