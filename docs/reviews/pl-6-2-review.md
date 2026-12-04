# PL-6.2 review: sending the brief (Stage 1 backend, Stage 2 web, two walks)

Dates: Stage 1 2026-12-03; Stage 2 and both walks 2026-12-03 to 2026-12-04. Branch `pl`. Plan: `pl-6-2-plan.md` (the top section says what the rulings changed). Plants: `pl-6-2-break-reverts.md`. Migrations: `pl-6-2-migration-rehearsal.md`. Design: `pl-6-2-design-differences.md`. Sprint record: `production-line-sprints.md`, section "PL-6.2 closed".

The first part of this file is the Stage 1 record as written then; Stage 2 and the two walks follow it under "Stage 2".

## One line per finished step

- **S0** Rulings applied to the plan (Q2 and Q10 changed); carry-overs C1 to C5 built or recorded (C1 backend-ready: the Messages roll-up row carries the creator id; C2 job-page wording for applied-then-invited; C3 `Pl61SilentAcceptTest` plant-proved; C4 walks job split in two and measured by CI; C5 tech-debt row 103).
- **S1** Four additive migrations (`wave_handoff_settings`, `handoff_briefs`, `handoff_brief_versions` and their scripts, `handoff_brief_reminders`), models, erasure registry entries, 12 audit cases and payload keys, `pl_migrations.txt`.
- **S2** Dates (pure `HandoffClock`, Monday to Friday, no holidays), agency rule keys in the agency settings, per-wave settings with an optional acknowledge date.
- **S3** `ApprovedScriptSet` and `HandoffReadiness`: one read path; Q10: the send payload names, per script, the market languages with no text; a script with no text anywhere is refused naming the script.
- **S4** `HandoffSendService`: checks (Q3 block or warn, Q2-style warning on the creator's own HARD blocks), marker lift, calendar entry, version 1, notification, audit; `HandoffLock` in the two client-answer services (Q1); lock order wave, slot, creator row, user row, assignment, brief (H9).
- **S5** Creator brief: allow-listed presenter, view, picture and thumbnail streams, viewed, acknowledge, decline (reason required), the new machine edge `endDeclinedAfterConfirmed`, the entry deleted and the hold released, card to Dropped, agency alerted.
- **S6** Send again, Send update, Change dates (admin and manager); a date change that moves nothing notifies nobody.
- **S7** Five notification types (four creator, one agency), mail view for "brief received" and "overdue" only, push copy, route keys, preference entries, 24 locales (machine-written).
- **S8** `handoff:sweep` (one command, `--now`, `--dry-run`, unique claim row per reminder), scheduled, acknowledge-overdue alert to creator and agency.
- **S9** Creator wording `confirmed` (list, detail, job page) behind the flag; a normal campaign gains no key and no query.
- **S10** `Pl62WalkSeeder` and `Pl62WalkCleanupSeeder` (states: ready, ready with gaps, sent, viewed, acknowledged, overdue, declined, updated) and their test.
- **S11** Migration rehearsal up, down, up on PostgreSQL 16 and 17: identical fingerprint and locks.

## Merge checklist (add to the PL merge checklist)

- [ ] **Production scheduler confirmed running** (a person has seen `schedule:run` or `schedule:work` execute in production). Without it no reminder and no overdue alert is ever sent; nothing in the code can tell.
- [ ] Runbook: one new scheduled command, `handoff:sweep` (safe on more than one server; `--dry-run` counts only).
- [ ] The 24 locales of the new copy are machine-written: native reading before release.
- [ ] Behaviour change for agencies: after the send the client's answer on that creator and on the sent script versions is locked; a decline moves the card to Dropped.
- [x] Linux walk baselines are NOT re-recorded in this stage; the new creator route (`creator.assignment.brief`) is in `apps/main/tools/walk/new-routes.mjs` with a reason, and `tests/unit/architecture/walk-new-routes.spec.ts` checks it (see Stage 2, H8).

## What the build found (all fixed in this stage)

- Postgres caught what sqlite did not, twice: the CHECK that pairs `declined_at` with `decline_reason` (decline without a reason returned 500; erasure wrote NULL) and the schema rollback list (the new tables must go down first). Decline now requires a reason and erasure writes `[erased]`.
- Reminder bodies were only the campaign name, identical to English in 23 locales; the "never ship English" test caught it. They now carry the same sentence as "brief received" in each locale.
- The "normal campaign" gate had not looked at the job page; a test was added (see the plants file).

## The first CI run (tip `ebf6f99e`, run `47189244521`) and what it found

Three jobs were red, all for the same reason: **I ran only `tests/Feature/Modules/*` folders locally and not `tests/Unit`, and not the admin app's Vitest**. (1) `PushEligibilityTest` and `EmailPreferenceGuardArchitectureTest` (both Backend jobs): the pinned lists of push-eligible types and of mail-guarded files lacked the new types and `HandoffNotifier`; the lists were updated and `Q9` got a real proof for "brief received" (it had one only for "overdue"; the first version of the guard comment claimed both). (2) `push-notification-types.spec.ts` in `apps/admin` (Frontend job): the admin filter and its 24 locale labels lacked the four creator hand-off types; added (labels are the push titles, machine-written). The Walks jobs (agency 126, creator 146) and Quick (Pint, Larastan) and the portal were green on the first run.

## Honest notes

- CORRECTED in Stage 2 (Part 0.1): Stage 1 built Send open to staff, which was wrong: the ruling is admin and manager only. Send now uses the `handoffCreators` ability; staff get 403 and see the status.
- A confirmed wave row costs one extra query (the marker's `confirmed_at`), flag on only.
- A creator can edit or delete her own `campaign_work` entry through the existing availability routes (existing behaviour; deleting it loses nothing the agency needs).
- Reminders are at-most-once: a crash after the claim and before the send loses that reminder, by design (never twice). A brief sent on the same day gets no reminder for a date that is already tomorrow or past, except acknowledge-overdue.
- Resend is rate-limited with `Cache::add` for 600 s (a cache, not a table).
- The walk seeder cleanup leaves creators, scripts and card columns in place (it removes hand-off rows, entries, notifications and audit rows).
- Not run locally: the whole suites (CI runs them); a native read of the locales; browsers (no web in this stage). Branch rulesets not read.

# Stage 2 (web) and the two walks

## What Stage 2 built

The Send dialog and the brief row on the wave creator card (state chip, reasons, actions); "Dates for creators" and "Notes for creators" on the wave; the agency rule in Settings; Send again, Send update, Change dates; the creator brief page (viewed, acknowledge, decline with a reason and a confirmation, the "updated" mark); the "Confirmed" wording for the creator; the calendar entry; the agency-side reading of another agency's entry; the quiet "not told" line and writing to an accepted-but-not-told applicant. Commits: `546f3dfc` (types), `114976e5` (agency), `d3875614` (messaging and calendars), `b571e56a` (creator), `ab364cb4` (presenters and seeder), `02d53698` (record, Playwright suite, CI step).

## Part 0: the wrong ruling (staff could send)

Stage 1 had built Send open to every role that manages creators. The ruling is **admin and manager only**. Fixed in `81ee3038`: Send, Send again, Send update and Change dates use the `handoffCreators` ability; staff get 403 and still read the status and the preview. The decline reason is returned to admin and manager only. Plant-proved (`Pl62RolesTest`); the Playwright test "staff cannot send" checks both the API (403 or 404) and the page (no Send button, the state chip still shown).

## First walk (Pedram, 2026-12-03) and its fixes F1 to F12

Fixes in `0d7b20f2`, `a9d8be37`, `0718157e`, `11d9975f`:

- F1 the creator calendar shows ONE entry for the brief, named, and it opens the brief; F2 the agency is told, as information, when a creator is working on another campaign; F3 the board drawer has a Detail tab for a wave hand-off; F4 "Confirmed", "Declined", "Not selected" on the card, the board and the Creators tab; F5 no Payments tab on a wave campaign; F6 the movement history reads in plain words; F7 messaging (list the not-told applicant, count only people's messages, offer the wave filters); F8 the brief page shows the setting and no time-zone line; F9 the overdue mail; F10 Copy link and Send email say why they do nothing when the portal address is unset; F11 the walk seed gains a block, two warnings, applied-then-invited, not selected, re-invited, a second shared wave and working client access; F12 UI locations.

## Second walk (Pedram, 2026-12-04) and its fixes A1 to A6

Everything passed except these, fixed in `bac8c415`:

- A1 "Working on another campaign, <dates>" is a blue information box with a calendar icon in the Send dialog, on the card and in the drawer. Blue means information, amber means a warning with "Send anyway", red means refusal; the three stay distinct.
- A2 the main Messages page did not list a conversation with an accepted-but-not-told applicant when the wave campaign was chosen in the filter. **Cause:** that applicant's conversation is a direct (relationship) thread, and the campaign filter hid every direct thread; the campaign facet and the roll-up only knew assignment threads. Now `MessageInboxQuery::untoldCreatorIds` lets the direct thread of an untold creator of the chosen wave campaign through (and under "Direct"). A thread with no human message still does not appear (the Q2 rule is kept).
- A3 the agency's thread shows "This creator has not been told they were accepted." above the composer. **Found in the third pass (2026-12-04, browser):** the first version of A3 was put in `RelationshipThreadView.vue`, which is the CREATOR's thread view; the agency uses `AgencyRelationshipThreadView.vue`. The Vitest test passed because it mounted the wrong component, and no browser test had looked at the agency page. Moved to the agency view; the creator's view is back to what it was; a spec on the agency view plant-proves it (`AgencyRelationshipThreadView.notTold.spec.ts`), and the Playwright test F7 reads it on the main Messages page at 1600 and 390.
- A4 one confirmed creator (Oskar) is also on the SECOND agency's roster, so that agency can be seen reading "Working on another campaign" with no name.
- A5 a spec for the untold applicant's row in `CampaignMessagesPanel`.
- A6 the client-comment marker in the G8 brief canary and the 0.3 untold-applicant canary are plant-proved (the 0.3 canary goes red only when the hidden-from-creator scope is off AND a route tells an existing assignment apart; the `for_wave` clause in `untoldCreatorIds` is defensive and cannot be proven by data).

## Third pass: the browser (Part B, 2026-12-04)

- B1 the Playwright suite `pl62` is now 18 tests (it was 12): "F2" (blue information, Bruno red, Clara and Dario amber), "F1" (one calendar entry, named, opens the brief; agency B sees dates and no name), "F3-F6" (Confirmed, Declined, Not selected; no Payments tab; drawer Detail has no draft, posting or contract words; history has no raw event key), "F7" (Astrid in the campaign Messages tab and in the main Messages list under the campaign filter, under Direct and with no filter; the not-told line), "F8" (setting shown, no zone line, title below the top bar), "F10" (two waves in the portal). They found two real things: A3 was in the wrong component (above), and the walk data did not turn the unified Messages inbox on, so the campaign filter did not exist on the walk stack (`Pl62WalkSeeder` now turns on `messages_v2_inbox_enabled`; the seeder test checks it).
- B2 every screen at 1600 and 390 was read one by one; the list and what looked wrong are in the final report of this round and in tech-debt rows 104 to 112.
- B3 (H8) the new creator route is in the walk tool's list with a reason (`apps/main/tools/walk/new-routes.mjs`); `walk.mjs --compare` tolerates exactly the listed ids and reports a listed id that has since entered a baseline; `walk-new-routes.spec.ts` checks that each entry is a real route, has a reason, names a flag-off spec that exists and is not skipped, and is not in a baseline; the flag-off proof is `CreatorBriefPage.spec.ts` ("flag off: the brief page is closed") and the Pest 404 tests. Plants: the page open with the flag off turns the spec red; a misnamed route or a renamed proof turns the architecture spec red. Baselines are not re-recorded. The `compare` function itself is not unit-tested (it lives in a script that starts a server); only the id matcher is.

## What Cursor did not view before the first walk

Before Pedram's first walk Cursor read **5 of the 12 screenshots** of the Stage 2 Playwright run (the cards, the Send dialog with its warning and its language note, the 390 px blocked send and the 390 px brief page). The other seven were taken and checked only for raw i18n keys, not looked at. The walk then found F1 to F12; several of them (one calendar entry per brief, the information line, the drawer, the wording) were visible in screenshots that were not opened. The agency calendar, the Messages page and the drawer had no browser test at all. Since then every screenshot of this pass was opened and read.

## The two commits whose message does not match their content

Found by diffing, not by memory:

- `02d53698` is labelled `docs(reviews)`, but carries the pl62 Playwright suite, its config, its global setup and kit, and the CI job (`.github/workflows/ci.yml`). A reader of the log would not know the CI changed there.
- `114976e5` is labelled `feat(strategy)`, but also changes `packages/client-view` (the client's answer bar, "locked since the brief was sent"), the notification templates and the key checks in `core/i18n`.

Neither commit is rewritten (history is already pushed in part); this note is the record.

## Honest notes (Stage 2)

- The first draft of the "Messages" proof for Astrid used the campaign filter on a database where the unified inbox was off; the test failed and showed the walk data gap above.
- Reminders are at-most-once (tech-debt row 104); the "Send again" limit is a cache key (row 105).
- The brief page title under the sticky bar (Pedram's walk) could not be reproduced in a desktop browser: the bar's bottom is at 65 px and the title's top at 130 px at 390 and at 1600, also after arriving from a scrolled page. It may only happen in the native app, which was not run (row 107). The Playwright test F8 checks the title is below the bar.
- While running the suite alone the Docker engine was stopped by mistake (a process listening on the mail catcher's port belonged to Docker Desktop and was killed together with the walk stack). Docker was restarted, the containers came back with their data, and nothing was lost; the lesson is to stop the walk stack by the PIDs of the processes it started, not by the ports.

## CI on the push (2026-12-04)

- **Run `47273974774` (tip `d988287e`): one red job, `Frontend (lint + typecheck + unit)`.** The failing test was `useShellBack.spec.ts`, "shows on every creator page that is neither a tab nor already carries its own back": the brief page (`creator.assignment.brief`, added earlier in this sprint) draws its own back link but was not in `SHELL_OWN_BACK_ROUTE_NAMES`, so the shell drew a second arrow. I had not run `src/composables` locally (the folders I ran did not include it, and a full suite is not run locally). Fix: the route name joins the "own back" list; the spec is unchanged. All other jobs were green.
- **`appIconAssets` in CI:** in that run the whole `apps/main` suite ran (463 files, 462 passed, 1 failed, the one above), so the two `appIconAssets` tests passed in CI as in row 106.
