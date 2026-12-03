# PL-6.2 review: sending the brief (Stage 1, backend)

Date: 2026-12-03. Branch `pl`. Stage 2 (web) is not built. Plan: `pl-6-2-plan.md` (the top section says what the rulings changed). Plants: `pl-6-2-break-reverts.md`. Migrations: `pl-6-2-migration-rehearsal.md`.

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
- [ ] Linux walk baselines are NOT re-recorded in this stage; the new creator routes are SPA-less in Stage 1 (H8 allow-list is Stage 2).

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
