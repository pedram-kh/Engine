# PL-7.3 — review (Stage 1: backend for the review player and revision rounds)

## RULING OF PEDRAM, 2026-12-09 (recorded at the start of Stage 2)

When the hook words of an **approved** ad change, the ad goes back to review for the agency. It replaces "approved ads stay locked"
for that one case. This confirms "Changed from the plan" item 2 below, which was left for Pedram to confirm or overrule. Also written
at the top of `pl-7-plan.md`.

Branch `pl`. Implementing agent: Claude Code. Prompt: "PL-7.3 STAGE 1: BACKEND FOR THE REVIEW PLAYER AND REVISION ROUNDS. ONE PUSH AT
THE END." Start tip `62f7faae606a72544a73b39da216b92b9bae296d` (= `origin/pl`, `0 0`, clean). No earlier session of this prompt left
commits or uncommitted work.

## PROD-DATA RISK for PL-7.3

**⚠ rows in existing tables, no schema change to an existing table.**

- **New tables, empty at deploy:** `editing_rounds`, `editing_ad_decisions`, `editing_comments`. The migrations are schema only,
  additive, with `SET LOCAL lock_timeout = '5s'` first. No command writes production data.
- **Existing tables that gain rows or values, only with `editing_enabled` on** (off at deploy; only Pedram flips it):
  - `editing_jobs` (PL-7.1 table; staging runs `eb58f889`, so no environment but local and CI has run it): a job's `state` becomes
    `changes_requested`, `in_review` again or `approved` (values its CHECK already allows), its `round` counts up, its `revision` grows.
    No new column.
  - `editing_ads` (PL-7.2 table, same status): an ad's `state` becomes `changes_requested`, `approved`, `uploaded` or `in_review` (values
    its CHECK already allows). No new column.
  - `notifications`: bell rows to the editor (changes requested, job approved) and to the agency's admins and managers (job resubmitted,
    job approved). One queued mail to the editor when changes are requested (the existing mail queue).
  - `audit_logs`: new actions with ids and codes only (no comment text, no note text, no file name).
- **Not touched:** `board_cards` and `board_card_movements` (the card stays In edits through PL-7; step f says why and proves it); the
  footage tables (frozen: staging runs them); every other table.
- **Erasure:** comments and decisions by an erased or deleted person are kept, the author shown as "a former team member" (ruling R2);
  the user columns are `nullOnDelete`. Nothing is scrubbed in the new tables when a creator is erased (agency's work about the ad).
- **With the flag off:** no row and no query in any of the three new tables (proved in step i).

No existing table changes its shape. The STOP condition of the prompt does not apply.

## Opening checks (2026-12-09)

- `git branch --show-current` → `pl`; `git fetch origin`; `git status` clean; `git rev-list --left-right --count origin/pl...HEAD` →
  `0 0`; tip `62f7faae`.
- CI at that tip: run `48189088878`, all 10 jobs success.

## What was built, step by step

Everything sits behind `editing_enabled` (no new flag). Commits: `aa118d22` (step a), `1dd2fac9` (steps b to i, backend),
`c3e8c300` (bells and api-client types), `50e538a6` (test limits written as numbers, found by break-revert G1), and the records commit.
Steps b to h are one set of services that call each other (a decision opens the round, the round decides the card and the bells), so
they were committed together, not one commit per letter.

- **a. Tables.** `editing_rounds` (one per "ask for changes" cycle of a job; number 1, 2, …; at most one `open` per job by a partial
  unique index), `editing_ad_decisions` (one row per decision: ad, version seen, `approved` or `changes_requested`, optional note,
  decider), `editing_comments` (version, time in ms, text, optional drawing as JSON shapes, done tick). Author and decider are an
  agency user OR a client person (`author_client_person_id`, `decider_client_person_id`, CHECK exactly one); PL-7 writes the user
  column only, so PL-8 adds client reviewers without changing these tables. Every user column is `nullOnDelete`. CHECKs on the
  states, lengths, time and the "exactly one author" rule (`ReviewSchemaChecksTest`, PG only, each with a valid row as control).
  Erasure registry: all three tables, kept (ruling). Rehearsal below.
- **b. Comments.** Reviewers (agency admin, manager, staff) and the job's editor may write; only on the ad's newest version, while the
  job is in review or changes are requested, never on an approved ad. Time 0 to the version's reported length plus one second (24
  hours if no length was reported). Text 1 to 2000 characters after trimming. Edit and remove by the author only (remove keeps the
  row, empties text and drawing). Only the job's editor ticks a comment done or undone; ticks are not needed to resubmit. A repeated
  `request_id` returns the first comment (double click). Listed per version in time order; the author of an erased or deleted person
  shows as `former_member`.
- **c. Decisions.** Per ad, by reviewers only, naming the version seen. Refused with `editing.version_changed` (409) if a newer version
  exists, `editing.already_decided` (409) if the ad is already approved or sent back. "Ask for changes" takes an optional note, but
  needs the note or at least one comment on that version (`editing.changes_need_comment`, 422; plan §2 table). The first ask opens the
  job's round; later asks join it. When every live ad is approved the job becomes `approved`.
- **d. The round for the editor.** `GET jobs/{job}/revisions`: the round, the note per ad, each ad's state and comment counts.
  `POST jobs/{job}/resubmit`: the job's editor only; needs a new finished version of every ad sent back (`editing.ads_not_fixed`,
  409, with the positions) and no open upload. Approved ads stay approved and locked (no upload, no comment). The round closes as
  `resubmitted`, the job is back in review.
- **e. Reads.** `GET jobs/{job}/review?version=`: the ads, each with its versions, decisions and comment counts; the chosen version's
  comments. Play and download links are not embedded: the screen fetches them from the PL-7.2 routes. Job rows and deliverables gain
  `round`; the deliverables counts gain `jobs_changes_requested` and `jobs_approved`. "Ready for the client" is true when every ad of
  every job of the wave is approved (unchanged rule from PL-7.2, now reachable).
- **f. The board card.** Stays in **In edits** for every PL-7.3 state. Reason: In edits is the only editing column that exists before
  PL-8 (plan Q23); PL-8 adds and moves "Client review" and "Approved by client". Proved: the card's column is `in_edits` after the
  first ask, the resubmit, the second round and the job's approval (one test, step f).
- **g. Notifications.** Three bells: `editing.ad_changes_requested` (to the editor), `editing.job_resubmitted` (agency admins and
  managers, and the staff member who assigned the job), `editing.job_approved` (editor and the same agency people). One mail, to the
  editor, for changes requested: **once per round** (the first ask), honouring the editor's mail preference; the bell rings on every
  ask. Strings in 24 locales; 23 machine-written, marked so in the files; none left in English (parity tests).
- **h. Audit and erasure.** Eight new audit actions; metadata holds ids, numbers, codes, a text length and a shape count, never text
  (G22, G23). Erasure of an agency reviewer, an editor and a creator: comments and decisions kept, author `former_member`; ads and
  versions kept (a creator's erasure still wipes version file names, the PL-7.2 rule).
- **i. Proofs.** Lock proofs B1 to B9 on PG16 and PG18; role and tenancy refusals with positive controls; flag off: all 47 editing
  routes answer 404, the payloads of the existing routes are byte-identical, no query touches the three new tables. Every new route
  is classified in `route-classes.php` (321 agency routes, 47 allowed for editors).

## Comment and drawing limits

| Limit                | Value                                                                                                            |
| -------------------- | ---------------------------------------------------------------------------------------------------------------- |
| Text                 | 1 to 2000 characters (trimmed)                                                                                   |
| Time                 | 0 to reported length + 1000 ms (24 h if no length); shown as m:ss.t by the screen                                |
| Comments per version | 1000                                                                                                             |
| Rate                 | 30 a minute and 500 a day per person (the existing `editing-comments` limiter, shared with the questions thread) |
| Double click         | same `request_id` (8 to 64 characters) returns the first comment                                                 |
| Shapes per drawing   | 20                                                                                                               |
| Types                | `pen`, `arrow`, `rect`, `ellipse`                                                                                |
| Colours              | `red`, `yellow`, `green`, `blue`, `white`                                                                        |
| Width                | 1 to 3                                                                                                           |
| Pen points           | 2 to 500 per pen; other shapes 2 points                                                                          |
| Coordinates          | 0 to 1, relative to the video picture                                                                            |
| Stored size          | 16 384 bytes of JSON at most                                                                                     |

The same numbers are in `packages/api-client/src/types/editing.ts`, with a parity test against the PHP constants.

## Tech-debt 150, settled

A hook added by "Send update" after the job was submitted used to give an empty ad to a job still "in review". Now, when a job past
editing (in review, changes requested or approved) gets a new script version, its ads are synced at once, under the job lock:

- a **new hook** gets an empty ad; the job opens (or joins) a round with cause `script_changed` and goes to changes requested; the
  editor must upload a version for it before resubmitting;
- a **changed hook** whose ad was approved goes back to `in_review`, marked "changed since upload" (see "changed from the plan" 2);
- a **removed hook** retires its ad, as in PL-7.2.
  Proved by "new hook sent after submit" (and its control, no change when the hook words are the same), and by B8/B9 on PG16 and PG18.
  Break-reverts G18 and P8: red.

## Changed from the plan, and why

1. **Steps b to h committed together** (above).
2. **An approved ad whose hook words change goes back to review.** The ruling says approved ads stay approved and locked. They do,
   against uploads and comments. But if the agency changes that hook's words with "Send update", the approved cut no longer matches
   the script; keeping it "approved" would send a wrong ad to the client in PL-8. It goes back to `in_review` for the agency to
   decide again (not to the editor). **For Pedram to confirm or overrule.**
3. **B4 of the plan's proof list was adapted:** the plan's "upload finishing while a decision is made" is proof B3 (the finish holds
   the job, the decision waits and is refused with `version_changed`).
4. **The mail goes once per round**, the bell on every ask (plan said "a mail for changes requested"; one mail per ask would mail
   the editor once per ad).
5. **Asking for changes needs a note or a comment**, as the plan's §2 table says; the prompt's "optional note" is kept (the note is
   optional when a comment exists).

## Migration rehearsal (up, down, up)

Throwaway containers `pl73-pg16` (16.15), `pl73-pg17` (17.12), `pl73-pg18` (18.7), database `pl73_mig_test` (dropped after).
Each new migration: up 13 to 19 ms, down 5 to 8 ms; `lock_timeout` 5 s set first. Locks taken on existing tables: up takes
`ShareRowExclusiveLock` on `agencies`, `users`, `client_people` and the editing parent tables (adding foreign keys); down takes
`AccessExclusiveLock` on the same (dropping them). Schema fingerprint identical after first and second up: PG16 and PG17
`9635be9b…` (3304 schema facts), PG18 `492b4b4c…` (4293 facts; a different number because PG18's catalogue differs, an inference: the fingerprints of
different major versions were not compared fact by fact).

## Runs (every number, with its database)

SQLite `:memory:`, by folder, `php -d memory_limit=1G vendor/bin/pest`:

| Folder        | Passed | Skipped      | Failed |
| ------------- | ------ | ------------ | ------ |
| Editing       | 193    | 6            | 0      |
| Strategy      | 848    | 44           | 0      |
| Agencies      | 382    | 1            | 0      |
| Tenancy       | 41     | 0            | 0      |
| Notifications | 378    | 0            | 0      |
| Waves         | 205    | 3            | 0      |
| Audit         | 50     | 0            | 0      |
| Erasure       | 341    | 1            | 0      |
| LockProofs    | 0      | 98 (PG only) | 0      |
| Console       | 119    | 0            | 0      |
| TestHelpers   | 146    | 0            | 0      |
| tests/Unit    | 223    | 0            | 0      |

PostgreSQL 16, database `pl73_test` on `pl73-pg16`, the same folders **file by file**: 304 files, 0 failed, 3075 passed, 4 skipped.
PostgreSQL 18, `pl73_test` on `pl73-pg18`: `Pl73ReviewLockProofsTest` 9 passed (166 assertions). On PG16 the same file: 9 passed (166).
After `50e538a6` (numbers written out): `ReviewCommentsTest` on SQLite, 33 passed (958 assertions); not re-run on PG16.

Static and front-end: Pint passed; Larastan on the whole project, no errors (peak about 626 MB RSS); `packages/api-client` 256 tests
in 12 files and its typecheck; `apps/main` architecture 1057 tests (81 files), composables 49, notifications 534, typecheck 0 errors,
prettier clean.

Break-reverts: `pl-7-3-break-reverts.md` (30 gates, 16 proof breaks; two proofs found to be held by foreign-key locks, explained there).

## Not run, not read, not proven

- **Not run:** whole suites locally (CI only); lock proofs on PG17; the Pl73 files on PG18 other than the lock proofs; any browser
  spec (no screen in this stage); the folders outside the prompt's list.
- **Not proven:** that B4 and B5 depend on the job lock (they are held by the foreign keys' key-share locks too; see break-reverts
  note 2); the 23 machine-written translations (need a native reading); mail rendering in a real mail client (the mail is tested by
  its subject, body and button in 24 locales, not looked at).
- **Not read:** the design frames (no screen built in this stage).

## House rules not followed

- Shell here-documents were used seven times against the house note: two Python edits, one commit message, one empty append
  while building the break-revert script, the append of this review's body, and two Python fixes of this file. No result depends on them; the edits were checked by tests and `git diff`.
- One PG16 chunk ran past the 10-minute tool limit and the harness moved it to the background; it was stopped by its task id and the
  rest ran in smaller chunks, files already logged skipped. No stray process (checked with `ps`).

## Throwaway resources

Containers `pl73-pg16`, `pl73-pg17`, `pl73-pg18` (created this session); databases `pl73_boot` (all three) and `pl73_test` (PG16 and
PG18). `pl73_mig_test` dropped. Their state at the end of the session is in the session report.

---

# PL-7.3 — Stage 2 (screens for the review player and revision rounds)

Prompt: "PL-7.3 STAGE 2: SCREENS FOR THE REVIEW PLAYER AND REVISION ROUNDS. NO PUSH." Start tip
`907850a612e755ef9dda8dc6474841b7c47d8d9b` (= `origin/pl`, `0 0`, clean); CI at that tip: run `48202332234`, success. No earlier
session of this prompt left commits or uncommitted work. Ruling of 2026-12-09 recorded at the top of this file and of `pl-7-plan.md`.

## Part 0: the runs Stage 1 left open (2026-12-09)

| File                                | Database                                    | Result                     |
| ----------------------------------- | ------------------------------------------- | -------------------------- |
| `Pl73ReviewLockProofsTest`          | `pl73_test` on `pl73-pg17` (17.12, created) | 9 passed (166 assertions)  |
| `Pl73/ReviewCommentsTest`           | `pl73_test` on `pl73-pg18` (18.7)           | 33 passed (958 assertions) |
| `Pl73/ReviewDecisionsAndRoundsTest` | `pl73_test` on `pl73-pg18`                  | 17 passed (691 assertions) |
| `Pl73/ReviewErasureAndAccessTest`   | `pl73_test` on `pl73-pg18`                  | 9 passed (324 assertions)  |
| `Pl73/ReviewSchemaChecksTest`       | `pl73_test` on `pl73-pg18`                  | 3 passed (89 assertions)   |

Each file run alone, `php -d memory_limit=1G vendor/bin/pest <file>`, `DB_*` set for that one command; `env | grep ^DB_` empty after.
