# Permanent deletion, workspace permissions and empty academic structure (2026-12-26)

Owner requests of 2026-12-26. They deliberately change earlier "archive, never delete" contracts for the records below. Migration `2026_12_26_000033_add_permanent_deletion_and_workspace_modules` is additive (two nullable columns) plus a narrow data tidy-up of unused automatic structure records.

## Students: permanent delete replaces archive

- `POST /students/bulk` or `/students/{id}/operation` with `action=delete` and `confirmed`. Only owner, delegate or platform admin; assistants get 403. The UI shows **Delete permanently** with an explicit "I understand" checkbox. Archive remains in the API for compatibility, and already archived students can still be restored or deleted.
- `App\Actions\PurgeStudent` runs inside the tenant-locked transaction. It removes study tools, file recipients, card, community answers, reports (files removed after commit), task assignments with changes and submissions, assessment results, answers, attempts and recipients, attendance records with changes, roster entries, enrollments and the student's portfolio and handles. A private class of that student is detached and archived.
- Payments stay. The profile and account become a nameless tombstone: «طالب محذوف» / Deleted student, no mobile, `deleted-{id}` username, random password, sessions revoked, soft-deleted, `student_profiles.purged_at` set. The tombstone keeps finance history and the student link reservation consistent, so an old link or card can never open a different student. The old username and mobile become free to reuse.
- Tombstones are excluded from bindings, the student directory including the archived filter, restore, and new finance entries. Finance history still lists them anonymously.

## Workspaces: archive, then restore or delete permanently

- Archived workspaces show **Delete permanently** in Admin > Teachers. `POST /admin/tenants/{id}/purge` needs `current_password` of the acting platform admin, `confirm_slug` equal to the workspace link and `confirmed`. Only from the archive; owners cannot reach it (admin guard). Throttled to 5 a minute.
- `App\Actions\PurgeWorkspace` deletes every row with that `tenant_id` in every table, then the tenant. Every tenant table has a non-null `tenant_id`, and cross-table keys are tenant-composite, so no other workspace can reference these rows. Foreign key checks are switched off only for this delete and always restored. The private directories `tenant-avatars/{id}`, `student-photos/{id}`, `portfolio/{id}` and `tenants/{id}` are removed after commit. A `platform_activity_logs` entry records the slug, with no personal data. Its links and portfolio handles become reusable.

## Groups, lessons and structure items

- Group delete (`DELETE /groups/{id}`) now works with history. It removes the group's schedules, lessons, roster, attendance with changes, enrollments, task and assessment target links. Assessments lose only their optional main group. Students, exams, tasks and results stay. It is blocked with a clear message when payments or salary items refer to its lessons (`academic.delete_money`), or when files are shared with that group only (`academic.delete_files`).
- Lesson delete removes its attendance too, with the same money rule.
- Structure items (`POST /academics/{type}/{id}/delete`) delete permanently once no group, term or (non-deleted) student uses them; otherwise `academic.delete_in_use`. Management only.

## Platform-granted permissions page

- `tenants.modules` (JSON, NULL = everything) holds the bundles in `App\Support\WorkspaceModules`:
  - `finance`: finance and salaries routes
  - `assessments`: exams, grades and the grade-result route
  - `progress`: attendance, tasks, individual reports and the student card
  - `library`: file library, portfolio editor, inquiries, public teacher page and public portfolios
- `RequireWorkspaceModule` (`module:` middleware) returns 404 to workspace accounts without the module. Platform admins keep access. Student record sections check the same map. Navigation and the grouped learning tabs hide missing modules through the shared `workspaceFeatures.modules` prop.
- **Admin > Permissions** (`GET /admin/permissions`, `POST /admin/tenants/{id}/permissions`) lists workspaces with grouped checkboxes for modules, teaching team, community and study tools. The team, community and study checkboxes were removed from the workspace edit form. Turning the team on or off still ends assistant sessions. Disabling hides; it never deletes data. Owners and delegates cannot change permissions.

## Academic structure starts empty

- A `NULL` structure now means no optional layer (template `custom`). New workspaces start with no years, terms, levels or subjects and no custom names. Groups always exist and use hidden default records, as before.
- The builder has its own page, `GET /academics/builder`: optional quick templates (start empty, school, levels, courses, private), one card per layer with a switch, Arabic names and optional English names, and the timezone setting. The academic page shows what was built: the ordered chain of switched-on layers, an **Edit structure** link, and the item tabs. With nothing built, it shows an empty state with **Build your structure** and a direct link to groups.
- Migration: workspaces with a `NULL` structure get an explicit one that keeps exactly the layers holding real records. Unused hidden defaults (`_default` level or subject, 2000-01-01 year) with no group, term or student are removed. User-created records are never removed.
- `academicTerms.layers` is now always shared for tenant pages.

## Portfolio starting content and student-side platform credit

- A portfolio that was never saved opens in the editor filled from `App\Support\PortfolioDraft`. It uses real names, the workspace name, its public subjects, a neutral headline and bio, and for teachers three editable service cards; for students skills and interests. Nothing is saved or published on GET. Student publication stays opt-in, and no qualification, result or testimonial is invented.
- The «بتقنية انطلاقة» footer credit was removed from the student layout. Staff, login and marketing pages keep it.

## Verification

`tests/Database/DeletionAndPermissionsTest.php` covers student tombstones with retained payments, workspace purge gates and cross-workspace isolation, module grants and denials, group and structure deletes with history, the empty structure and builder, and portfolio starting content. Existing structure tests were updated for the new empty default. The sample seeder sets the school structure explicitly.
