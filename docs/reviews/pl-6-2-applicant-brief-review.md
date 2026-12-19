# Fix 1 (pl): the brief for an accepted applicant who has not been told yet — review

**Status:** built on branch `pl`, 2026-12-17, with the merge of `main` (AH-124) under it. Pushed 2026-12-18 at `66c4a238`: **CI red** (two text checks, German and Dutch); fixed in `2ecb1cef` and pushed 2026-12-19 at `d21b27a7`: **CI run 50505446503 green** (attempt 2; attempt 1 red on two known flaky tests, rows 122 and 224). See "Push and CI (`pl`)". Not deployed.
**Plan and rulings:** `docs/reviews/applicant-brief-and-ah124-plan.md` (Q1 to Q7 and a to f of 2026-12-16; the reviewer's additions of 2026-12-17 at its top).
**Commits:** `3b03af81` `chore(merge): bring main's ah-124 fix into pl`; `5bd6d7f5` `fix(strategy): show the brief block for an accepted applicant not told yet`.
**Break-reverts:** `pl-6-2-applicant-brief-break-reverts.md`.

## PROD-DATA RISK: NONE

Web only, on `pl`, behind the hand-off flags (nothing from `pl` is on production). No migration, no server code, no data command, no setting, no flag. The button now shown calls the send route that already exists; it writes what it writes for any creator. A server test file and a browser spec are added.

## What was built

1. **The card** (`apps/main/src/modules/strategy/handoffLogic.ts`, `showsHandoff()`): the condition that hid the Brief block for an untold applicant is gone. The block shows as for any creator: the state for everyone, "Send brief" for admin and manager only (`actionsFor()`, unchanged). A Declined card with nothing sent still shows nothing. The "Not told yet" chip stays until the brief is sent; the send lifts the marker and the chip goes by itself.
2. **The Send dialog** (`HandoffSendDialog.vue`): for an untold applicant, one quiet line under "{name} is told, and the scripts below go out as the brand approved them.": **"{name} applied and has not been told yet. Sending the brief tells them they are confirmed."** (ruling Q1). Key `app.strategy.handoff.dialog.untold`, in all 24 `app.json`: English by hand, **the other 23 machine-written**, register as each file's own "who" line (German "du" style; the others as they are).
3. **No server change.** The server always allowed the send (plan 1a); a server test now pins it.

## The merge of `main` into `pl` (step C)

`origin/main` at `c63fc956` merged with `--no-ff` (`3b03af81`). Two conflicts, both kept in full: `AcceptInvitationPage.spec.ts` (pl's PL-7.1 group and main's AH-124 group, added at the same place) and `docs/tech-debt.md` (pl's rows to 224, then main's AH-124 section with rows 225 and 226). `http.ts` merged by itself: the retry sits inside, and both `onUnauthorized` and pl's `onNotFound` see the final answer only; pl's `PUT` is a guarded write, so it is retried too. Added on `pl` (plan, "Decided here" 3 of AH-124): `onNotFound` sees the final answer only (419 then 404 fires once; 419 then success fires none), and the resend keeps the method for `PUT`. The client portal has its own client (`apps/portal/src/api/portalApi.ts`), which has retried a 419 once since PL-8; it is not changed.

## Tests and checks (2026-12-17, branch `pl`, one at a time, in the foreground unless said)

Throwaway set-up, all mine and made in this session: PostgreSQL 17 container `ah124-pg17` (127.0.0.1:55124), a mail catcher `ah124-mail` (axllent/mailpit) and an object store `ah124-minio` (bitnamilegacy/minio), both started from images already on this Mac, with no download (the PL-9 browser runs need both); databases named `ah124_*_e2e` and `pl62_e2e`, created fresh before each run, the name printed before each, dropped after. Every setting for one command only; Redis pointed at a dead port. **Never** `catalyst`, `catalyst_demo`, `pl8_walk`, a `catalyst-*` or a `pl8-walk-*` container: the local `catalyst-mailhog` holds port 1025, so the specs were pointed at my own catcher.

| Check                                                                                                                                                | Result                                                               |
| ---------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------- |
| Vitest `api-client` `http.spec.ts` (after the merge)                                                                                                 | 75 passed                                                            |
| Vitest `apps/main` folders `auth` 539, `agency-users` 37, `tests/unit/architecture` 1074 (after the merge)                                           | passed                                                               |
| Vitest `handoffLogic.spec.ts` + `HandoffStep.spec.ts`                                                                                                | 48 passed                                                            |
| Vitest `apps/main/src/modules/strategy` (the folder)                                                                                                 | 627 passed (50 files)                                                |
| Vitest `tests/unit/architecture` (i18n parity among them), after fix 1                                                                               | 1074 passed (81 files)                                               |
| Pest `tests/Feature/Modules/Strategy/Handoff` (SQLite in memory; `-d memory_limit=1G`, CI uses 2G: the default 128 MB ran out once, at no test)      | 174 passed, 2 skipped (PostgreSQL only); the three canary files pass |
| Pest `Pl62SendTest.php`                                                                                                                              | 10 passed                                                            |
| PHPStan and Pint on `Pl62SendTest.php`                                                                                                               | clean                                                                |
| `vue-tsc` main, admin, portal; `tsc` api-client; ESLint on the changed files; Prettier on every changed file                                         | clean                                                                |
| **Browser, new** `apps/portal/playwright/pl62/pl62-applicant.spec.ts` (`--project=applicant`, own seeded world)                                      | 7 passed                                                             |
| Browser, the sprint's specs (rule 11; PL-9), each alone on its own database: `pl91-drafts` 15, `pl91-limits` 4, `pl92-concepts` 6, `pl92-scripts` 10 | all passed (the counts of `pl-9-2-screens-review.md`)                |
| Browser, the suites that hold the untold applicant, each alone: `pl61` 16, `pl62` (the existing spec) 18, `pl63` 19                                  | all passed (the same counts)                                         |
| Audit, Erasure, Tenancy folders                                                                                                                      | **not run locally, by ruling b**; CI runs them                       |

The three containers are removed when this work is done.

**The new browser spec, test by test** (Katarína Nagy: applied, application pending, in a wave slot, in the walk data):

1. The agency accepts her application in the browser (Applications tab, Accept, a fee typed, Send offer). Her slot reads "not told yet"; her own account still says the application is pending, and no campaign.
2. Set-up: one script written, sent and approved, and the client's yes, through the product's own services (see "Decided here", 2).
3. The card, as admin at 1600 and at 390 and as manager at 1600: "Not told yet", "Ready to send", "Send brief". The page made **no request to a brief route** before the click.
4. The card as staff: "Ready to send", "Not told yet", no "Send brief".
5. Before the send, her own screens: Job posts reads "Applied"; nothing says candidate, confirmed or brief; her campaign list is empty.
6. The Send dialog at 390: the new line, word for word; Cancel; her account still has no campaign. At 1600: the line, Send; the card reads "Brief sent" and "Confirmed", "Not told yet" is gone. The slot reads not told = false, state sent.
7. After the send, as Katarína at 390 and 1600: the campaign page says "You are confirmed for Bolt Scripts Campaign. Your brief is ready."; the brief opens.

The one mail of the run (the brief notice to Katarína at the send) went to the throwaway sink.

## Push and CI (`pl`)

**First push, 2026-12-18, with Pedram's word.** `git branch --show-current`: `pl`; `a4abc6e2..66c4a238`; `origin/pl...HEAD` = `0 0`.

**CI run 50318220628 at `66c4a238`: completed, failure.** Green: Backend quick (Pint + Larastan); Backend (hermetic Pest + Pest on SQLite); Backend (Pest on PostgreSQL, whole suite); Portal; E2E portal; Walks agency 126 and creator 146. **Red: Frontend**, the unit step of `apps/main`: 2 failed, 7419 passed (519 files, 1 failed). Skipped because Frontend was red: E2E main and E2E admin.

**The two failures:** `src/core/i18n/pl62Keys.spec.ts`, "de: every key has text and keeps its placeholders" and the same for "nl". The test wants each language's placeholders to match the English. The German and Dutch texts of the new dialog line (`app.strategy.handoff.dialog.untold`) named `{name}` twice; English names it once. The page would have shown the name twice, harmlessly, but the rule is the rule. **My miss:** before the push I ran `tests/unit/architecture` (the i18n parity checks there) and the strategy folder, not `src/core/i18n`, where this test lives.

**Fix, `2ecb1cef`:** the second mention reads "die Person" (German) and "deze persoon" (Dutch); still machine-written. Every one of the 24 files now holds `{name}` exactly once in that line (counted).

**Checks after the fix (2026-12-18, `apps/main`, one at a time):** `pl62Keys.spec.ts` red on the old text (2 failed, 49 passed), green on the new (51 passed), `git status` showing only the two files in between (break-revert F5); the folder `src/core/i18n` 428 passed (21 files); the folder `src/modules/strategy` 627 passed (50 files); Prettier clean on both files. **Not run again:** the browser specs (no page, script or English text changed: the two lines are German and Dutch text only; the specs read English).

**Second push, 2026-12-19, with Pedram's word.** `git branch --show-current`: `pl`; `66c4a238..d21b27a7` (`2ecb1cef`, `d21b27a7`); `origin/pl...HEAD` = `0 0`.

**CI run 50505446503 at `d21b27a7`, attempt 1: failure, two jobs, neither in this work.** (1) Backend (Pest on PostgreSQL, whole suite), job 155837844084: 1 failed, 4 skipped, 7513 passed; the failure is `Pl61NormalCampaignUnchangedTest`, story `wave-four`, step `agency_board`: the same three cards in another order. The board loads its cards with no stated order; tech-debt **122** (open since 2026-12-06 as "unexplained"), now explained, its evidence added there. (2) E2E main SPA, job 155840676633: the PL-8X step, `pl8x-progress.spec.ts:433` failed at line 469 (the pop-up after the pointer's travel), 3 passed, 2 did not run, the later PL-9 steps skipped; tech-debt **224**, its third sighting. Between `66c4a238` (where both jobs were green) and `d21b27a7` only two German/Dutch lines and three records changed.

**Attempt 2 (only the two failed jobs run again, as for row 224 on 2026-12-16; no code changed, nothing pushed): completed, success, all ten jobs green.**

| Job                                       | Result at `d21b27a7`                                                                                                     |
| ----------------------------------------- | ------------------------------------------------------------------------------------------------------------------------ |
| Backend quick (Pint + Larastan)           | success (attempt 1)                                                                                                      |
| Backend (hermetic Pest + Pest on SQLite)  | success (attempt 1): hermetic 139 passed; SQLite 7292 passed, 226 skipped                                                |
| Backend (Pest on PostgreSQL, whole suite) | success (attempt 2, job 155854747721): 7514 passed, 4 skipped                                                            |
| Frontend (lint + typecheck + unit)        | success (attempt 1): main 7421, admin 779, api-client 274, client-view 163, ui 47, design-tokens 42 (+1 todo)            |
| Portal (lint + typecheck + unit + build)  | success (attempt 1)                                                                                                      |
| E2E portal                                | success (attempt 1)                                                                                                      |
| E2E main SPA                              | success (attempt 2, job 155854748196): the main suite 163 passed, every PL step after it passed, PL-8X included, 0 flaky |
| E2E admin SPA                             | success: 2 passed                                                                                                        |
| Walks agency 126, creator 146             | success (attempt 1)                                                                                                      |

**The green tip for staging is `d21b27a7`.** Committed after it and not pushed: `309c2725` (the CLAUDE.md rule on locale changes, Pedram's ruling of 2026-12-19) and the commit with this record and rows 122 and 224; they change no build.

## Decided here (for the reviewer)

1. **Plan 1.3, "the `WaveCreatorCard` spec":** there is no such file; the card's tests live in `HandoffStep.spec.ts`, which mounts the Creators step with its cards. The three cases are there (admin and manager, staff, and the dialog line both ways).
2. **Plan 1.6, the path:** the application is the walk data's (Katarína applied; pending), the acceptance is clicked in the browser, and the script's approval and **the client's yes are set through the product's services, not clicked in the portal** as the plan said. The portal's own creator approval is covered by the PL-5.1 suite; the card reads the same answer either way (here it reads "Recorded on the client's behalf by Ada Admin"). If the reviewer wants the portal click in this spec, it is one more test.
3. **The new spec runs locally only.** CI runs the agency app's PL browser specs (`pl71` to `pl92`), not the portal's PL-6 suites (`pl61`, `pl62`, `pl63`); the new spec lives with them and runs the same way. Run alone: `--project=applicant`.
4. **Where the dialog line sits:** right under the "who" line, above the scripts and the dates ("above the dates", plan 1b).
5. **The Send dialog does not close with Escape** (it is `persistent`, older than this fix); the spec closes it with Cancel.

## Found (older than this fix, not changed)

1. **On a campaign for a wave, the Accept box asks for a fee and the server drops it.** "Send offer" stays off until a fee is typed (`OfferFieldsForm.vue:81`), but the silent acceptance creates the candidate with no offer (`WaveApplicantCandidates.php:32-42`): Katarína's assignment has no fee (read in the throwaway database) and her campaign page says "Fee: —". Same box as tech-debt 223 (its words promise an invitation). **Tech-debt 227**, for PL-10 with 223.
2. **Two lines in a row in the dialog for an untold applicant:** "{name} is told, and the scripts below go out as the brand approved them." then "{name} applied and has not been told yet. Sending the brief tells them they are confirmed." Both are true (the first means "by this send"), but they sit close; for Pedram's walk to judge. Not changed.
3. **The creator's campaign page says "Back to invitations"** for Katarína, who applied and was never invited. Older wording; noted for the walk, no row.

## The picture guide (ruling e)

Three lines added to the guide's text (`apps/main/tools/user-guide/stages/s05.mjs`, `s07.mjs`), each under "Not in this picture": 05-03, the untold creator's card, "Sending the brief is what tells them (07-02, 07-03)"; 07-02, an untold creator's card has the Brief block and Send brief; 07-03, the dialog's extra line. The guide's example has no untold creator ready for a brief (Nina Holub, the guide's untold applicant, is moved to Not selected in 07-04 and never sent a brief), so no picture shows the new state; the browser spec above does. **Guide run** (`make.sh`, its own throwaway containers and database `guide_e2e`, run twice: the first copied the guide's scripts before the three lines were written, so the second is the run that counts): green both times (558 s, 560 s), coverage green, every README written; the texts differ from the first run by the three lines only. **Every changed picture read**, old and new side by side, the changed area of each (86 pictures): **one changed in what it shows**, 07-02b: Nina Holub's card, accepted and not told, now has its Brief block ("Not ready": the brand has not approved this creator; this creator has no script yet), where it had none. The other 85 changed only in dates and times (the example is built on the day of the run: Dec 16 to Dec 17), one reference code (07-10, made new each run) and one avatar colour (08-06, 08-07). 05-03a and 07-04, where Nina also appears, changed only in dates. The second run against the first: 46 pictures, times and edge shading only, all read the same way. Committed: 88 pictures (the 86, plus three that changed only in the second run, less one back as it was); each was read. `build.sh`: the four PDFs rebuilt (agency 85 screens, creator 7, editor 13, client 28); the pages with the three lines and 07-02b read (agency.pdf pages 91, 118, 119, 121). **The locked site was not built** (it needs the password): Pedram rebuilds it himself (the command is at the top of `build.sh`). Recorded in `docs/user-guide/PLAN.md` (item 5).

## Pictures

**Read, line by line** (`/tmp/pl62/shots`, run 4 unless said): `u1-card-untold-admin-1600`, `u1-card-untold-admin-390`, `u1-card-untold-manager-1600`, `u2-card-untold-staff-1600` (run 5, after the test was made to scroll to the card; in run 4 it showed only the top of the page, so that picture proved nothing), `u3-creator-jobs-before-390`, `u3-creator-assignments-before-390`, `u4-send-dialog-untold-1600`, `u4-send-dialog-untold-390`, `u5-card-after-send-1600`, `u6-creator-confirmed-390`, `u6-creator-confirmed-1600`, `u6-creator-brief-390`, `u6-creator-brief-1600`; and the failure pictures of runs 2 (the Accept box asking for a fee), 3 (the dialog at 390, not closed by Escape) and the browser break-revert (the page top: the card's block never came). **Not read:** run 5's pictures other than `u2` (they replaced run 4's, same run, same checks).

## Not run, not read, not proven

- **Not run:** staging; the walk; the portal click for the client's yes in the new spec (Decided here, 2); WebKit and Firefox (the configs have Chromium only); the Audit, Erasure and Tenancy folders locally (ruling b); whole suites locally (CI runs them).
- **Not proven:** that Pedram reads the two dialog lines as clear (Found, 2).

## Walk (Pedram, on staging; plan §5, steps 4 to 9)

4. As agency admin: a campaign for a wave; a creator applies; accept the application. Expect: nothing reaches the creator (no mail, no notice; their application still reads "Applied"). (The Accept box asks for a fee: tech-debt 227.)
5. Add the creator to the wave, approve a script, approve the creator for the client (portal or "Record on the client's behalf"). On the card: "Not told yet" **and** the Brief block, "Ready to send", with "Send brief".
6. As a staff member of the same agency: the Brief block shows the state, no "Send brief".
7. As admin, open "Send brief": the new line. Close without sending; as the creator: still nothing.
8. Send. The card reads "Confirmed" and "Brief sent"; "Not told yet" is gone. As the creator: one notice, the campaign reads "Confirmed", the brief opens.
9. The wave's Progress page: before step 8 "Send the brief" counted this creator and its link now lands on a card with the button; after step 8 it no longer counts them.
