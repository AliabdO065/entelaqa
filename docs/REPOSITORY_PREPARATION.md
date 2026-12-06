# Entelaqa repository preparation

Prepared for the owner-requested GitHub repository. No remote publication is performed by this preparation.

- Canonical display name: Entelaqa / انطلاقة. Composer root package: entelaqa/platform; npm root package: entelaqa-platform.
- Removed 285 obsolete QA/export/cache files (35.5 MiB). Preserved the latest platform-guide PDF byte-for-byte and verified every existing private media file was unchanged.
- Source documents and guide JSON/renderer remain available for maintenance. The generated export directory retains only the latest PDF.
- Upload exclusions cover .env, local tools/databases/backups, dependencies, private uploads, runtime output and workstation-specific operator notes. The latest guide PDF is explicitly included.
- Existing live database names, database users, preference/session cookie identifiers and historical audit identifiers remain compatible; the fresh-install environment example uses DB_DATABASE=entelaqa.
- Dependency requirements and locked package versions were preserved.
- Before any push, review the staged file list and credential scan, and reconcile the remote repository initial README without replacing local work or force-pushing.
