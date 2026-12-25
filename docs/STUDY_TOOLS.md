# Student study tools (2026-12-25)

Owner request: give students a personal study space they want to open every day, even when no teacher has published anything new. For now, a student must still belong to a teacher's workspace. Standalone student subscriptions, public signup and payment remain out of scope.

## Enablement

- A platform administrator chooses, per workspace, which tools to enable in the workspace create/edit form: `planner`, `focus`, `cards`, `notes`, `grades`. They are stored in `tenants.study_tools` (JSON list, `null` = none). Migration 000031 is additive, and every existing workspace starts with no tool enabled.
- `WorkspaceRequest` prohibits `study_tools` on owner/teacher settings routes, so a teacher can't enable tools on their own. Values are allowlisted (`StudyTools::TOOLS`).
- Turning a tool off hides it and fails closed (403/404) for reads and writes, without deleting any saved data. Turning it back on shows the same data again.
- The shared `workspaceFeatures.study` prop contains only the route workspace's enabled tool keys. It is used for navigation; the controller and the locked action recheck the tenant flag server-side.

## Privacy and ownership

- `/{teacherSlug}/study/{tab?}` and `POST /{teacherSlug}/study/{operation}` exist only for the signed-in **student** of the route workspace. Owners, delegates, instructors and platform administrators receive 403. Students' personal notes and self-recorded grades are not educational records maintained by staff, and no staff view exists.
- Every query is scoped to the route tenant and the signed-in student's own profile. Record ids from another student or workspace resolve to 404. `study` is now a reserved slug.
- Writes run in a transaction that takes a shared lock on the tenant row (rechecking the enabled tools), then an exclusive lock on the student's own profile (bounding caps and concurrent writes).
- These items are the student's own personal data, so the student may permanently delete their own planner items, cards, notes and grades after an explicit confirmation. This is a documented exception to archive-first deletion, which still applies to all staff-maintained records. Archiving a student keeps their study data.

## Tools

- **Today:** current/longest streak, a nudge when nothing was done today, today's due/undated goals and tasks, the nearest upcoming exam countdown, due card count, a 7-day focus chart and achievements.
- **Planner:** goals, tasks and exams with optional subject/date. Toggle done/undone; overdue highlight. Cap 300.
- **Focus timer:** 15/25/45/60-minute sessions with a 5-minute break, using wall-clock end times (no drift). A completed or early-finished session (≥1 minute, ≤180) is posted with a client UUID. The `(tenant, student, client_key)` uniqueness makes repeats idempotent. Nothing is kept in browser storage.
- **Review cards:** decks of question/answer cards with Leitner boxes 1–5 (intervals 1, 2, 4, 8, 16 days; a miss resets to box 1, due today). Review mode and a quick multiple-choice quiz built from the student's own cards in one deck (needs ≥4 distinct answers). Showing answers is allowed because the student wrote them. Assessment answer-key rules are unaffected. Cap 2,000.
- **Notebook:** titled notes (≤20,000 characters) with optional subject, client-side search, and optimistic `revision` checks against stale saves. Cap 300.
- **My grades:** self-recorded school/university marks with exact `DECIMAL` storage. Per-subject and overall averages are computed in SQL as total scored / total possible. These are never mixed with the workspace's released assessment results. Cap 500.
- **Streaks and achievements:** `study_days` gets one row per student per local day (workspace timezone) when a session is logged, a card is reviewed or a planner item is completed. Badges are derived on read, with no stored awards.

## Verification

`tests/Database/StudyToolsTest.php` covers:
- admin-only enablement and allowlisting;
- disabled tools failing closed while data is kept;
- staff denial;
- same-tenant other-student and cross-tenant 404s;
- toggling, deletion and streak days;
- Leitner scheduling, idempotent sessions, minute bounds and stale note revisions;
- exact grade averages, streak/longest calculation and the card cap.
