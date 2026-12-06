# Maintained Arabic product guide

The owner requested a PDF describing Entelaqa's implemented features, exact role capabilities and domain/hosting options, updated with future features or when explicitly requested.

## Authoritative artifacts

- Editable source: `docs/PLATFORM_GUIDE_AR.json`.
- Offline renderer: `scripts/build-platform-guide.mjs`.
- Delivered latest PDF: `docs/exports/Entelaqa-Platform-Guide-AR.pdf`.
- Generated HTML preview, source/PDF hash manifest and review images: `docs/exports/`.
- Earlier PDFs are preserved by content hash in `docs/exports/archive/` when replacing an existing PDF.

Generated exports are ignored; source and renderer belong with project documentation. Exports contain no environment files, actual account identifiers or learner records. The PDF is a business/product reference, not a production access credential or service contract.

## Update workflow

1. Read the relevant module docs and inspect Policies, IdentitySession/module restrictions, InstructorAccess, routes, requests and actions. A Policy method alone may not describe an accessible feature. Resolve historical documentation against current implementation.
2. Update feature pages, each affected role page, all permission matrices, limitations and roadmap. Distinguish editing general workspace settings administratively from impersonating the owner in the own-portfolio editor. Preserve student-only task progress and scope assistants to assigned work.
3. Increment `meta.version`, set the actual Cairo review date and append a changelog row. Update existing tests/evidence statements accurately; do not imply a previous test run certified a new feature.
4. For pricing updates, consult official provider pages. Preserve currency, tax context, term, upfront cost, annualized equivalent, promotion eligibility and renewal. Never infer a 12-month checkout price from a 24-month offer. An unclear live price must remain unverified, not replaced with an archived number. Specific domain names remain candidates until checked and purchased explicitly.
5. Run `node scripts/build-platform-guide.mjs`. It embeds the project's licensed Cairo fonts, produces an A4 RTL tagged PDF with links/outline/page numbers and validates schema, layout, page count and font embedding. The build is offline and never accesses the application database or `.env`.
6. Inspect cover, role/matrix pages, pricing pages and the final references in print layout. Check RTL/LTR mixing, clipped content, source links, calculations and selectable text. Review the manifest and actual PDF when a viewer is available.
7. Deliver the latest PDF link and a concise update summary. Preserve previous reviewed editions. This happens during subsequent project work; no background schedule or external publishing is implied.

## Runtime

Uses the already installed `playwright` dependency and local Cairo Arabic/Latin variable WOFF2 files. Windows uses the installed Google Chrome when available; other environments need an already available Playwright Chromium. No new application dependency or PDF service was installed. Node is used to build the document, not as a production application requirement.

## Edition 1.0

Reviewed 2026-12-06: 23 chapters plus cover and contents, 25 A4 pages. Covers product, implemented workflows, admin/owner/instructor/student/guest, three permission matrices, security/current limitations, domain names/extensions/registrars, all four displayed Hostinger KVM offers, selected DigitalOcean Basic and Forge plans, all five displayed netcup x86 VPS G12.5 offers, unverified Hetzner pricing, budgets, monitoring, recovery, launch and maintenance.

“All options” means the relevant options investigated for this project, not every hosting vendor or custom plan in the world. The guide explicitly marks unverified prices and name availability. Its economical hosting scenario complements, rather than silently replacing, the earlier DigitalOcean-oriented plan in HOSTING_AND_CAPACITY_PLAN_AR.md.

Verified first edition: the final build produced 25 pages, embedded fonts and 37 clickable links; layout checks found no overflowing chapter or horizontal text overflow. Cover, permission matrix and infrastructure chapters were visually inspected, and the actual PDF was opened in Chrome's PDF viewer to verify Arabic rendering/page count. JSON encoding and renewal arithmetic were checked; `node --check` and the new source/renderer Prettier checks passed. No application code, accounts or database changed, so application workflow tests were not rerun for this documentation task.
