# PL-6.3 review: footage upload and review, Stage 1 (backend)

Date: 2026-12-04. Branch `pl`. Stage 2 (web and app) is NOT part of this stage and is not built. Read with `pl-6-3-inventory.md`, `pl-6-3-plan.md` (its top section lists what changed), `pl-6-3-break-reverts.md` and `pl-6-3-migration-rehearsal.md`.

## S-steps (one line each)

- **S1** Four migrations (`footage_submissions`, `footage_slots`, `footage_clips`, and a widened CHECK on `handoff_brief_reminders`), three models, `FootageLimits` (2 GiB, 16 MiB parts, link lifetimes, 7-day idle, 30-minute stuck); rehearsed up, down, up on PostgreSQL 16 and 17.
- **S2** B-roll gets a stable `ref` on new brief versions with the flag on; `FootageSlots::reconcile` makes and reconciles slots (new open, removed hidden with the clip kept, changed keep their clip, approved-and-changed goes back to "to review"); a clip uploaded against a position code is adopted by the shot now at that line and code.
- **S3** The storage seam `FootageStorage` with the real S3 multipart client (`S3FootageStorage`), an in-memory fake and a file-backed fake for the tests, and a MinIO contract test (local only).
- **S4** Creator routes (`footage` page, start, part links, resume, complete, abort, "what I actually said", submit) with the three-step complete (A: lock and mark; B: outside any transaction, store parts, size and bytes checked; C: commit, supersede, delete the old object after the commit), and the ISO-BMFF sniffer (MP4 and MOV by bytes).
- **S5** Submit and re-submit, the board card move to Submitted, decline refused once footage is submitted (`brief.footage_submitted`), and the old draft form closed for a wave creator with the flag on (`assignment.draft_not_for_wave`, Q4).
- **S6** Agency review routes (`footage`, play, download, approve, re-film with a required note), the `reviewFootage` ability (admin, manager, staff; send-brief abilities unchanged), the derived "Footage approved".
- **S7** `handoff:footage-sweep` every 15 minutes (abandoned and never-started uploads, stuck finishes, purge of replaced and aborted objects), "date passed" for film-by and upload-by only while footage is not submitted (once each, claim rows), the creator notification `handoff.footage_creator`, audit actions with erasure decisions in the same commit, erasure rules (footage kept; file names and "what I said" scrubbed).
- **S8** Gates G1 to G7 with tests, lock proofs on PostgreSQL (four RACE proofs and five HOLD proofs), break-reverts (`pl-6-3-break-reverts.md`).
- **S9** Carry-over row 109 (API part): the campaign Messages tab row of a not-told applicant shows the last message of her direct conversation. Seeders `Pl63WalkSeeder` and `Pl63WalkCleanupSeeder` with three real small videos.

## Rulings built as written

Q1 (no background upload; resume from the last finished part, no assumption of transcoded input), Q2 (Send update with clips present: nothing refused, nothing deleted), Q3 (footage kept on erasure, **Pedram's ruling of 2026-12-04**), Q4 (old draft route closed for a wave creator), the review ability, B-roll refs, decline refused after submit, reminder kinds with a new migration (NOT VALID, then VALIDATE), "replace" correct with or without bucket versioning, and the "not built" list (Browse files, orientation and format checks, "48 hours", "re-films left", take history, back-translation, send or preview as client) is not built. Nothing was found that could not be built as written, so I did not stop at any step.

## Merge checklist

1. **Footage retention period: OPEN POINT FOR JORDAN.** There is no deletion rule for kept footage. Tech-debt row 113.
2. **Draft privacy line for Jordan** (Pedram's ruling of 2026-12-04, footage is kept on erasure): _"Videos you upload for a campaign stay with the agency that asked for them, even after you delete your account. When you delete your account we remove your name, the file names of your videos and anything you wrote about them. [How long the videos are kept: to be decided.]"_
3. **Scheduler: `handoff:footage-sweep` is a NEW scheduled entry (the tenth in `bootstrap/app.php`; my earlier note called it the fifth of the PL entries, which I could not confirm by counting)**. The scheduler must be running; without the scheduler abandoned uploads and replaced objects pile up as invisible objects. Every 15 minutes, `withoutOverlapping`. `--dry-run` exists.
4. **Versioned bucket (question for the colleague, C5).** "Replace" deletes the old object after the new one finished. If the media bucket is versioned, a deleted 2 GB object stays as a hidden old version: the colleague's noncurrent-version expiry rule cleans it. The code does not purge versions.
5. **The colleague's list, C1 to C5 (from the inventory), none of it checked by me (no AWS access):** C1 CORS for the web origins (`GET`, `HEAD`, `PUT`, expose `ETag`); C2 CORS for the app origins `capacitor://localhost` and `https://localhost` (`PUT`, expose `ETag`); C3 lifecycle: abort incomplete multipart uploads after 14 days (our sweeper does it at 7); C4 IAM of the API role: `PutObject`, `AbortMultipartUpload`, `ListMultipartUploadParts`, `GetObject`, `DeleteObject`; C5 is the bucket versioned.
6. Env: the footage storage uses the existing `media` disk; no new variable.
7. Migrations: four, in order; the fourth changes an existing table (`handoff_brief_reminders`), see the rehearsal for the locks.
8. Notification copy is English in 23 languages (row 114).

## PROD-DATA RISK

**LOW.** Three of the four migrations create new tables. The fourth widens a CHECK on an existing table (`handoff_brief_reminders`): every old value is still allowed, so no row can fail it; production rows were not read, the table may hold some. It holds an ACCESS EXCLUSIVE lock through the validate (milliseconds on a small table; row 117). Nothing writes data in a migration. The routes are behind the hand-off flag; a normal campaign makes no query to a footage table and no Pennant read (proven by test).

## Honest notes

- **The first break-revert pass found six gates and every lock proof without teeth.** What was found, and what was done, is in `pl-6-3-break-reverts.md`. The four RACE proofs are not sensitive on their own; the HOLD proofs are the proof (row 115).
- **The old draft finding was corrected.** My inventory said the old draft route was wholly open for a wave creator; in fact `init media`, `complete media` and `submit draft` were reachable through three different checks. All three are closed now.
- **The controller's `Gate::authorize('reviewFootage')` cannot be reached alone by any request** (tenancy refuses a person without a role earlier): second layer, proven through the ability itself.
- **The client-person case was not exercised through a portal session on these routes.** The portal guard is separate; these routes sit behind the agency guard. Tested: signed out, another agency's admin, a creator, an unrelated user, and a member whose invitation was never accepted.
- **The MinIO contract test ran locally only** (two tests, passed on `pl63-minio`); CI has no MinIO, so CI runs the logic against the in-memory store only (row 116).
- **Slots are made lazily** at the creator's first look, and reconciled at Send update only when a submission exists.
- **The agency's "not submitted by the date" alert reuses the existing `agency_alert` type.**
- **Guard tests I had not run were red on the first full run, and are fixed:** a helper name clash (`told()`) that made the whole Strategy folder a fatal error, the Pl25 cleanup-seeder guard, the notification counts in the web preferences and push-column specs (16 to 17 toggleable, +6 rows). These are the places where CI went red three times before; the extra folders in the rule found them.
- **Pest `Strategy` folder, first full run on SQLite: one failed (the Pl25 guard); then fixed and the whole folder re-run: green.** The first PostgreSQL pass of that folder ran while I was editing code for Larastan; the affected folders were re-run on PostgreSQL after the last edit (Footage, the lock proofs, Messaging roll-up).
- **The agency walk failure was neither the product nor the walk's mock; it was a time bomb in the walk tool, and it fails on every commit since 2026-12-04 07:31:23 UTC.** `walk.mjs --set agency` replaced the global `Date` of the node process with the frozen day 2026-11-09 11:00 UTC. Playwright reads that same `Date.now()` when it sets the page clock (`clock.setFixedTime`) and the page works out how long ago that was; once the frozen day is more than 2^31 ms (24 d 20 h 31 min) in the past, no timer in the page ever fires. `untilStable` (a `setTimeout` loop) then never returns and the open takes 120 s. Proof: the same hang on `d7b45a25` (Mac and Linux Docker), the CI pass at 05:54 UTC and fail at 08:16 UTC on the same day, and a node-only probe (frozen 24 days back: timer fires; 25 days back: never). Fix: only the mock fixtures read the frozen day (`walkNow` / `walkDate`), the global `Date` is real; fixture output is byte-identical (checked); pinned by `tests/unit/architecture/walk-clock.spec.ts` and break-reverted (old global freeze back: red). Baselines not re-recorded, allow-list not widened.
- **The first CI run (`47296100473`, tip `576a7444`) was red, on folders and files I had not run:** (1) `NoVacuousNegationsTest` caught my own vacuous negation (above); (2) the web spec `historyReasons.spec.ts` needs a written reason for the new board event `wave_creator.footage_submitted` (mapping and English text added in all 24 locales, English as placeholder); (3) the agency walk job timed out opening `/` three times (`opening / took longer than 120 s`); it passed on the previous tip, so it is either a flake or a real effect of this push, see the CI section.
- Test copy of the walk videos was made with ffmpeg inside a throwaway container, see `database/seeders/walk-media/README.md`.

## Not run, not read, not proven

- **Not run:** a real bucket (versioning, lifecycle, CORS) and a real browser or phone upload (Stage 2 and the colleague); the web and the app (Stage 2); the Playwright suites; the `tests/Feature/Modules/Media` folder does not exist.
- **Not read:** any `.env` file or value; production data; the databases `catalyst` and `catalyst_demo` (never touched); the live bucket.
- **Not proven:** timing of the 2 GB upload on a phone; transcoded-versus-original behaviour of the picker (Stage 2); the client-person session on the footage routes (above); noncurrent-version cleanup (colleague).

---

# PL-6.3 Stage 2 (web and app), Pedram's walk and the walk fixes

Date: 2026-12-05. Branch `pl`. Machine-written copy in 23 languages (not read by a native speaker).

## Stage 2 in short

The creator brief page carries the upload (one slot per hook, line and B-roll shot; pick or record; resumable multipart; replace; "What I actually said"; Submit with a warning for empty B-roll). The agency has "Review footage" (a dialog: play, download, approve, ask to re-film with a note), the board mark ("Footage approved" and the like), and the notification. The app uses the same page and a new picker plugin (see the merge checklist).

## What was and was not viewed in a browser BEFORE the walk

- **Viewed:** the Playwright pass of Stage 2 (creator upload, resume, replace, submit at 390; the agency review dialog and board at 1600), every screenshot read.
- **Not viewed before the walk:** a creator with TWO approved scripts; Submit with B-roll empty (the warning); an unacknowledged creator (closed slots); the review dialog under each filter; the campaign page and the card drawer of a wave campaign at 390; another agency's calendar label. The seed had no such creator. These are exactly the places where the walk found problems (A1 to A9).
- **Not played before the walk:** a real iPhone clip. Only the three small ffmpeg clips (H.264) were uploaded.

## The walk (Pedram, 2026-12-05, `pl63_walk`)

The flow works end to end. His own iPhone HEVC `.MOV` (131 MB) uploaded and played in his Chrome. He found the nine items of Part A and asked for a seed that shows them (A10).

## Playback results

- **Real Chrome 158 on this machine (probe, `canPlayType`):** H.264 "probably", HEVC "probably", VP9 "probably"; the `video/quicktime` container string answers empty, the codec strings are what counts.
- **Bundled Chromium:** this probe could not launch it on this machine (the executable is not in the path this shell sees), so **no bundled-Chromium result is claimed**. The Playwright specs ran in whatever Playwright resolved; none of them asserts that a clip PLAYS (they assert the player opens and that no video starts by itself).
- **Pedram's iPhone HEVC `.MOV`, 131 MB:** plays in his Chrome (his report). Not tried by me in any browser, not tried in Safari or Firefox.

## The fixes (A1 to A10)

| item | what was built                                                                                                                                                                                                                                                                                                                                                                                                                                                                 |
| ---- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| A1   | One collapsible group per script ("Script n", summary with counts, "N of M uploaded" and the "Updated" mark); the first open, the others closed; a real button with `aria-expanded` and `aria-controls`, Enter and Space. Every hook, line and B-roll card carries its own slot. The separate "Your footage" list is gone. Overall progress, keep-open line and Submit stay at the bottom.                                                                                     |
| A2   | "I have read it" sits under the dates and notes, above the script groups; the slots are closed until it is pressed. The server refuses a start before acknowledgement (`footage.not_acknowledged`, 409). "Send update" asks nothing again. **Decision:** it sits above the groups, not above the first group's content, because it must be above every upload control.                                                                                                         |
| A3   | "Saving…", "Saved" and a plain error beside the box; saved on leaving the box, after a pause, and when the page is left.                                                                                                                                                                                                                                                                                                                                                       |
| A4   | Web: "Keep this page open while uploading". Native app: "Keep the app open while uploading" (decided by `isNativePlatform()`, not by the look).                                                                                                                                                                                                                                                                                                                                |
| A5   | A changed slot on a locked page says the agency will ask for a re-film if one is needed; an open slot keeps "Check that it still fits".                                                                                                                                                                                                                                                                                                                                        |
| A6   | Wave campaign with hand-off on: the card drawer has "Review footage" on the Detail tab, no Drafts tab, no empty bar; the campaign page has no Drafts tab. Normal campaigns are unchanged (proven by tests).                                                                                                                                                                                                                                                                    |
| A7   | The review dialog has one fixed size under every filter (a Vuetify scrollable dialog sizes its card by `flex: 1 1 100%`, which beat `height`; fixed with the basis), framed sections, no video starts by itself, a playing video stops when its section leaves the list, ONE "All clips are approved" banner at the top (the empty bar was Vuetify's `flex: 1 1` alert with a basis of zero; the whole shorthand is reset).                                                    |
| A8   | An approved clip can be changed to "Ask to re-film" (note required). **Server rule:** allowed until editing starts, that is while the creator's board card is NOT in `in_edits`, `client_review` or `approved`; after that `footage.editing_started` (409). The footage leaves "Footage approved". Approve stays disabled on an approved clip. Proven by Pest (both sides of the rule) and by Playwright (the card moved to "In edits" gives the plain message in the dialog). |
| A9   | Another agency's view of a creator reads "Working on a campaign"; the Send dialog and the sender's own card keep "Working on another campaign".                                                                                                                                                                                                                                                                                                                                |
| A10  | `Pl63WalkSeeder`: Oskar (nothing, not acknowledged), Nora Two-Scripts (two approved scripts, the second with 2 lines and 2 B-roll shots, so the warning and the two groups show), Emil half uploaded, Filip submitted, Zuzana re-film asked, Hana approved, Dana clips and then an update; all acknowledged except Oskar.                                                                                                                                                      |

## Findings of this pass (found by running, fixed)

- The review dialog's height did not hold with an empty filter (172 px against 810): Vuetify's `flex` basis beat `height`. Found by the A7 spec on its first run.
- The approved banner was 18 px high, text clipped, even with `flex-shrink: 0` (the basis was the problem). Found by the A7 spec.
- A hard-coded `rgba(...)` in the dialog was caught by `no-hard-coded-colors.spec.ts` (replaced by the theme variable).
- An ESLint error (`_gone` unused) and three Larastan errors in earlier PL-6.3 tests were found by the whole-project runs and fixed (no rule loosened).
- Old PL-6.2 test "Drafts is not touched by the rule" contradicted A6 and was changed with it (the Drafts tab now follows the Payments rule).

## Tests, runs and break-reverts

Playwright `pl63` (19 tests, run alone, DB `pl63_e2e`): green, including the clock (film-by and upload-by "date passed", once each, nothing on a second run) and the agency screens at 390. Break-reverts for every item are in `pl-6-3-break-reverts.md` (section "Walk fixes"). The folder runs of the close-out:

| Run                                                                                                                       | Result                                                                                                                                               |
| ------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- |
| Vitest `apps/main`: strategy, creators, campaigns, boards, messaging, notifications, core/i18n, composables, architecture | 548, 573, 414, 183, 521, 446, 301, 54, 992 passed                                                                                                    |
| Vitest `apps/admin`, `apps/portal`, `packages/api-client`                                                                 | 754, 90, 249 passed                                                                                                                                  |
| Pest on SQLite (Strategy, Campaigns, Creators, Portal, Notifications, Boards, Audit, Erasure, tests/Unit)                 | all green (skips: 44, 4, 0, 2, 0, 0, 0, 1)                                                                                                           |
| Pest on PostgreSQL 16 (own throwaway container, DB `pl63_pest_test`, removed after)                                       | all green, same folders                                                                                                                              |
| Pint, Larastan (whole project), vue-tsc (main, admin, portal), ESLint (main, admin, portal)                               | clean (ESLint warnings only: `one-component-per-file`, `no-v-html` in old code)                                                                      |
| Prettier                                                                                                                  | my files clean; `apps/admin/index.html`, `apps/main/index.html` and `i18n-never-english-new-types.spec.ts` were already unformatted and are not mine |

Pest needs `php -d memory_limit=1G` for the Campaigns, Creators and Erasure folders on this machine (the 128 MB default of the CLI ends them in a fatal error before any test).

## Screenshots read (B2)

Each was opened and read. First visible line in brackets. Creator pages: Oskar `a2-closed-1600` ("Back, Your brief for Bolt Scripts Campaign, I have read it button under the dates"); Nora `a1-nora-1600-closed` ("Your brief ... Acknowledged, Script 1 open"), `a1-nora-1600-two-open` ("Script 1 closed, Script 2 open, 5 of 7 uploaded"), `a1-nora-1600-broll-warning` ("Some B-roll shots are empty", a bottom sheet), `a1-nora-390-closed`, `a1-nora-390-two-open`, `a1-nora-390-broll-warning` (same three at 390); `a3-saved-1600` ("Hook A, Saved"), `a3-error-1600` ("Not saved. Your words are still here"); Dana `a5-dana-1600` ("The agency sent an update", Script 1 with the Updated mark), `a5-dana-390`; earlier flow shots `upload-empty-1600`, `upload-uploaded-1600`, `upload-refused-1600`, `resume-offered-1600`, `resume-failed-1600`, `submitted-390`. Agency: `board-1600`, `a6-campaign-no-drafts-1600` ("Bolt Scripts Campaign, tabs Overview to Settings, no Drafts"), `a6-drawer-1600` ("Assignment, Detail, Review footage"), `a6-review-from-drawer-1600` ("Hana Horváthová · footage, All clips are approved."), `review-dialog-1600`, `a7-filip-all-1600`, `a7-filip-amended-1600` and `a7-filip-refilm-1600` ("No clips match this filter." in the same size), `a7-filip-unreviewed-1600`, `a7-hana-approved-1600`, `a8-refilm-on-approved-1600` ("Ask to re-film"), `a8-after-refilm-1600` ("Oskar Nagy · footage", banner gone), `a8-editing-started-1600` ("Editing has started on this footage"), `a9-other-agency-availability-1600` ("Working on a campaign" whole, not cut), and at 390 `b2-campaign-390` (side menu open beside the page, board cut off), `b2-campaign-menu-closed-390`, `b2-drawer-390`, `b2-review-hana-390`, `b2-review-hana-refilm-390`.

Seen and not changed: at 1600 the Submit warning is a narrow bottom sheet, not a centred dialog (the creator area's native look; the same on every dialog there). At 390 the agency app opens with its side menu beside the page (page-level, not PL-6.3). "Invite creators" over the status chips at 390 (row 98).

## Not run, not read, not proven

- **Not run:** a real phone and the native app (the A4 app wording is proven by a unit test that fakes the platform, not on a device); the bundled Chromium playback; Safari and Firefox; the light theme; full suites locally (CI does).
- **Not read:** any `.env` file or value; production data; the databases `catalyst` and `catalyst_demo` (never touched).
- **Not proven:** native reading of the 23 machine-written languages; a re-film note in the app; timing of a 2 GB upload on a phone.

## CI, first run of the push (run `47544294446`, tip `1af7e22e`)

Green: Portal, Backend (hermetic Pest and SQLite), Backend (Pest on PostgreSQL, whole suite), Backend quick (Pint and Larastan), Frontend, Walks creator 146 and agency 126, E2E admin. **E2E portal was red**: the **PL-6.2 Playwright spec** failed on three assertions that my own earlier changes had made out of date, so the PL-6.3 steps after it (database, bucket in MinIO, the pl63 suite) were **skipped, not run**. The three, found by running that spec locally for the first time in this stage (18 tests, it had not been run since the walk fixes):

1. "Change dates" read the date field's value as an ISO day; the date fields are now read-only text with a calendar menu (tech-debt row 112, built in Stage 2). The test now opens the calendar and picks a day.
2. "Another agency sees Working on another campaign" and 3. "the wave campaign has a Drafts tab": both are the new rulings (A9 and A6). The tests now state the new rulings (and check that "another campaign" is NOT shown to another agency). No assertion was loosened: each now asserts the new, stricter fact.

The pl62 spec is green locally (18 of 18) after these changes. What the object-store service did in CI (started, bucket made, whether pl63 uploaded there) is **not known from this run**: the steps were skipped. See the next run, below.
