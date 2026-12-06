# Quick polls and weekly challenges

2026-12-03 input change requested by the owner: English title/body/location and poll labels are optional in the community editor. Arabic remains required where it was required. `CommunityContent` trims text and fills missing/blank English from the matching Arabic value before validation, and is also reused by `ManageCommunity` for direct domain calls. Storage stays bilingual/non-null where planned; no schema change or automatic translation service. Supplied translations remain unchanged apart from surrounding whitespace. Types/length limits and distinct effective poll options remain enforced. Duplicate choice messages are now explicit Arabic/English sentences instead of default technical field-path errors. This applies to announcements, activities, polls and challenges, not a blanket rewrite of other domain forms. Published interactive immutability, tenant ownership and server deadlines are unchanged.

Authorized extension to the private workspace community, 2026-11-18. Read alongside COMMUNITY.md. No dependencies, chat, ranking, notifications, numeric grading or public access are introduced.

## Behavior

Owners and explicitly scoped administrators create bilingual polls or challenges as drafts, then publish them to the whole workspace. Polls have 2–6 distinct bilingual options and one choice per student, changeable until closing (maximum 30 days). Counts are visible to staff; students receive aggregate counts only after their own vote or after closing. Individual voter identities are never returned. This is private voting, not a promise of anonymous database storage.

A weekly challenge accepts one final text answer (2,000 characters) with explicit confirmation, within at most seven days. Repeating exactly the same submission is idempotent; editing a final answer is rejected. Staff review as Completed or Needs work with optional private feedback (1,000 characters). Only the submitting student can view their own answer/feedback. A new challenge is created manually each week; no automatic publishing or scheduler is implied. It does not affect exam results, task progress or attendance.

Published interactive content, options and deadlines are immutable. Create a new post for corrections and archive the old one; archive retains participation and audit history. Account archive never removes votes/answers. Draft options can be replaced before publication. All body/answer/feedback text is escaped.

## Schema migration 000016

`community_posts`: adds nullable UTC `closes_at`, four allowed kinds, a shape CHECK (interactive posts require start/close and no capacity) and unique `(tenant_id,id,kind)` for parent-type foreign keys. Existing announcement/activity rows are preserved.

| Table | Fields beyond tenant ID, ID and timestamps | Boundaries / indexes |
| --- | --- | --- |
| community_poll_options | community_post_id, post_kind=poll, position, label_ar/en VARCHAR(200) | Composite tenant/post/kind FK; unique tenant/post/position and tenant/post/id |
| community_poll_votes | community_post_id, poll_option_id, student_profile_id, revision | Composite tenant/post/option and tenant/student FKs; unique tenant/post/student; option count index |
| community_challenge_submissions | community_post_id, post_kind=challenge, student_profile_id, answer_text, status, feedback, reviewed_at, revision | Composite tenant/post/kind and tenant/student FKs; unique tenant/post/student; tenant/post/status/id review index; review-state CHECK |

Foreign keys restrict deletion. Rollback refuses existing interactive posts, including drafts, to protect history. No sample posts are seeded into the application database.

## Authorization and HTTP

Existing protected `/community` mounts remain under `/{teacherSlug}` and `/admin/tenants/{adminTenant}`. New suffixes:

| Method / suffix | Permission |
| --- | --- |
| POST /{communityPost}/vote | Active own-tenant student; own profile resolved server-side |
| POST /{communityPost}/submit-challenge | Same, explicit final confirmation |
| GET /{communityPost}/answer | Own student's saved text only; published challenge |
| GET /{communityPost}/submissions | Authorized staff, 20 answers/page |
| POST /{communityPost}/submissions/{engagementSubmission}/review | Authorized staff; nested tenant/post binding and revision |

All paths above follow `/community`. Policies, Form Requests, CSRF and existing scoped mutation throttles apply. Submitted identity/role/tenant overrides are prohibited. Votes and answers take shared tenant/post locks and an exclusive own-student lock; authorization refresh happens after locking. Staff changes use exclusive tenant/post locks. This serializes participation for one student while permitting different students to participate concurrently. Deadlines are checked on the server after locks. Unique constraints remain the final duplicate defense. Conflicting stale edits return 409. Logs contain actor/post/action IDs only, never answers, feedback or votes' option text.

Inertia props expose challenge metadata/own feedback, never answer text or peer submissions. Own answers and staff review lists use private no-store JSON, held only in component memory and aborted/cleared on close/navigation/pagehide. No answer drafts enter Inertia history or browser storage. Student poll props contain null counts before release; the server does not rely on hiding UI elements.

## Verification

`CommunityEngagementTest` covers result gates, changing/idempotent votes, stale revisions, final-answer retries, private own-answer retrieval, review permissions, feedback visibility, deadlines, archive retention, identity injection, wrong option/post and tenant boundaries. Existing community activity tests remain required. See TEST_PLAN_AR.md for operator walkthrough. Final execution results are recorded after checks are complete, not inferred from test source.

### Executed local checks, 2026-11-18

- New migration up/down/up on a disposable prefixed MySQL 8.4 database cloned from schema only; fictional sample seeding passed. No real account rows were copied.
- Full configured MySQL suite: **153 tests / 2,448 assertions passed**. After adding three more adversarial/query tests and the transaction-time deadline guard, the focused community suites were rerun: **16 tests / 248 assertions passed**, including **8 engagement tests / 148 assertions**. These counts overlap; they are not summed or presented as one full 156-test run.
- Configured Frontend PHP suite: **22 tests / 407 assertions passed**.
- `verify-engagement-concurrency.php`: independent simultaneous PHP processes proved one persisted vote for identical retries and one accepted final answer for competing submissions.
- Playwright community + engagement files: **6 tests passed (3.2 minutes)**, including actual poll creation, vote/change, final answer, own-answer reading, peer privacy and teacher feedback. Both directions/appearances were exercised at 360/390/768/1440px. Mobile Arabic dark and desktop English light screenshots were inspected visually.
- Prettier check, ESLint, Vue/TypeScript checks, production Vite build and Pint checks passed. No packages or lockfiles changed.
- Existing local database received only migration 000016 after an ignored private logical backup. Existing user/admin password hashes and session versions were compared in memory and remained unchanged. No sample posts were added to that database.

The Windows Playwright launcher waited during web-server teardown after workers had exited; only its temporary PHP server on 8049 was stopped to let the successful runner finish. The application server/MySQL were preserved. This local feature verification does not replace production backup restore, device, capacity, SMTP or HTTPS acceptance checks. Previous audit evidence remains historical.

### Optional English verification, 2026-12-03

Pint, Prettier, ESLint, Vue/TypeScript and the production build passed. The complete disposable MySQL suite passed: 169 tests / 2,674 assertions; Frontend PHP: 22 tests / 409 assertions. Added coverage checks all four Arabic-only post kinds, English fallback, supplied translations, malformed/oversized values and localized duplicate choices. A real Chrome session at 390px verified the Arabic duplicate error contains no technical field paths, English inputs are optional, and Arabic-only poll creation succeeds. The mobile modal screenshot was visually inspected; its save footer remains visible. Only a uniquely owned temporary database with fictional fixtures was used and removed; application data was unchanged.

Poll display update, 2026-12-03: the shared CommunityEngagement component displays only the rounded locale-formatted percentage beside each poll option for student and staff views. Raw vote counts and the separator are omitted from option labels. A visible poll without votes shows 0%; the existing server result-visibility gates and vote calculations remain unchanged.
