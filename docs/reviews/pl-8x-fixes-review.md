# PL-8X walk fixes — review (2026-12-13)

**PROD-DATA RISK: NONE for existing data.** One new migration, `2026_12_13_100700_add_last_sending_to_client_ad_batches_table.php`: two
nullable columns without a default (`last_sent_at`, `last_sent_by_user_id`) on `client_ad_batches`, a table that exists on no server yet
(PL-8 is pushed, not deployed). Schema only, `lock_timeout` first, in the PL migration list. No row is written or changed by it. No data
command, no scheduled job, no new flag, no new environment name.

**C and E needed no migration.** Only item 5 did.

Rulings: `pl-8x-plan.md` §R.X. Break-reverts: `pl-8x-fixes-break-reverts.md`. Pushed before the re-check by Pedram's decision; CI was not
waited for.

## Where it started

`origin/pl` at `b6a936ec`, CI run 49056891421 green. On top, local only, the 13 commits of PL-8X up to `fd40d363`. Working folder clean.

## Commits of this part

| Commit     | What                                                                                                                 |
| ---------- | -------------------------------------------------------------------------------------------------------------------- |
| `33648a38` | The rulings R.X.1 to R.X.18 in the plan                                                                              |
| `8a8f8e1e` | Backend of the Progress view: creators counted per step, who is held and why, the Next bar leads with the amber step |
| `4e5fa0c0` | Backend: the editor ticks and asks under a client's comment; the batch keeps its last sending (the migration)        |
| `6599a387` | Portal: the Ads list in three groups, three cards on Home, the Library folds                                         |
| `206b3427` | Agency, editor and Progress screens                                                                                  |
| `77aa9554` | Browser checks, and three faults they found (see below)                                                              |
| `ad39dd3c` | A fault the walk stack showed: an amber Strategy with the grey line no longer said who holds it                      |

The commit with this text goes on top.

## Each item

| Item | Ruling | What changed, and where                                                                                                                                                                                                  |
| ---- | ------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| 1    | R.X.1  | Button "Job brief and files" beside the round's title (`EditorRevisionPage.vue`); line "Changes requested: open round N" at the top of the job page (`EditorJobPage.vue`)                                                |
| 2    | R.X.2  | "Send to editor" scrolls to the first note box and puts the cursor in it (`ClientBatchPage.vue`)                                                                                                                         |
| 3    | R.X.3  | A small button "Open batch <name>" in place of the blue link (`AgencyReviewPage.vue`)                                                                                                                                    |
| 4    | R.X.4  | 16 px between "This wave" and "Client batches" (`DeliverablesView.vue`)                                                                                                                                                  |
| 5    | R.X.5  | "Sent again <date> by <name>" (`ClientBatchPage.vue`, `ClientAdBatches::sendAgain`, the migration). The first sending's date is kept as well                                                                             |
| 6    | R.X.6  | "Sent · sending 2" in the steps row and "Waiting for the client · sending 2" (`clientBatchView.ts`)                                                                                                                      |
| A    | R.X.7  | The ads play, the message stands where the client reads it, a missing name reads "(no name yet)" (`ClientAdPreview.vue`). The smaller version, see below                                                                 |
| B    | R.X.8  | Waves fold, the newest is open, creators side by side, one "Download all" when a wave has one creator (`BrandAdLibrary.vue`; the portal's `AdLibrarySection.vue`)                                                        |
| C    | R.X.9  | The same tick box on the client's comments. The editor and the agency see it; no portal answer carries it (`EditingComments`, `EditingReviewReader`, `ClientAdFeedback`)                                                 |
| D    | R.X.11 | Home shows three "Review N ads" cards and "Show all N" (`HomePage.vue`)                                                                                                                                                  |
| E    | R.X.10 | "Ask the agency" under a client's comment. Stored as internal, shown to the agency in a frame "Internal (the client never sees this)". The rules of the one comment scope class did not change (its explaining text did) |
| F    | R.X.13 | The pop-up has its own column on the right and a thin line to its "i". Nothing covered at 1600 and 1280 (`ProgressRail.vue`, `ProgressRoundInfo.vue`, `progressCurves.ts`)                                               |
| G    | R.X.14 | Green outline "in progress", with its legend entry                                                                                                                                                                       |
| H    | R.X.15 | One line per step, counted over creators; one or two held creators are named, more are counted (`WaveProgressPicture`, `progressView.ts`)                                                                                |
| I    | R.X.16 | Only the grey line once the wave is past Strategy                                                                                                                                                                        |
| J    | R.X.17 | The Next bar leads with the action at the amber step; the rest under "Also waiting"                                                                                                                                      |
| K    | R.X.12 | "To review", "With your agency", "Approved", with counts; the last two folded (`AdsPage.vue`)                                                                                                                            |
| 7    | R.X.18 | `~/pl8-walk/WALK.txt` (outside the repository): F1 names the way to the job page; F4, F10, F15, F16, P4 and two notes follow the new screens; 17 new lines X1 to X6 and XA to XK                                         |

New texts are in 24 languages: English written, 23 machine-written by a script, not read by a native speaker.

## Built differently, or chosen while building

- **A is the smaller version.** Sharing the client's own pages would move about 2,000 lines (batch, folder and ad page, conversation,
  footer, decision panel, downloads, submit dialog and their styles). They are tied to the portal's calls, addresses, frame and texts in
  24 languages. With several creators the client first sees a page of creators; the preview lists every creator's ads at once.
- **J, "newest work last"** is read as the order that was there: work closest to the end of the line first. At one step, the agency's own
  work comes before other people's.
- **H:** when every creator is at a step for the plain reason nobody is named ("0 of 1 creator …"). The steps no longer say how many ads
  are approved, only how many creators.
- **E, the agency's side:** the agency reads the question but cannot answer inside that frame: "Reply" there goes to the CLIENT. Not ruled,
  not built (open question 1).
- A batch that was sent again before this migration keeps the first sending's line; there was no date to take.

## Faults found while checking, all fixed

- Item 3's button had no border: the review page did not load the editing style sheet.
- Item 1's line on the job page had the browser's link colour.
- "All closed" stood after the creators' line, where it read as if the creators were closed. It now follows the rounds.
- With R.X.16 the names of the creators who hold an amber Strategy were gone as well. Seen on "Scripts Wave 1" in the walk stack, where
  amber stood without a reason. A test was written, seen red, then fixed (`ad39dd3c`).

## Tests

Backend, one file at a time, each in a clean shell; SQLite in memory and PostgreSQL 16 (`pl8y_api_test`). The backend did not change after
these runs.

| Folder                          | SQLite                            | PostgreSQL 16                       |
| ------------------------------- | --------------------------------- | ----------------------------------- |
| Editing                         | 52 files, 444 passed, 11 skipped  | 52 files, 453 passed, 2 skipped     |
| Portal                          | 51 files, 399 passed, 2 skipped   | 51 files, 401 passed                |
| Audit                           | 8 files, 50 passed                | 8 files, 50 passed                  |
| Erasure                         | 29 files, 341 passed, 1 skipped   | 29 files, 342 passed                |
| Tenancy (with its unit folder)  | 7 files, 48 passed                | 7 files, all passed, see the note   |
| Strategy (with its unit folder) | 106 files, 852 passed, 44 skipped | 106 files, all passed, see the note |

253 files on each, every run ended without an error. **Note:** the log lost the count of three files (`UspApiTest`, `BelongsToAgencyTest`,
`ScriptEstimateTest`); their runs ended clean. Counted again: 22, 7 and 4 on SQLite, `UspApiTest` 23 on PostgreSQL; the two unit files
were not counted again on PostgreSQL. Without them PostgreSQL has 41 (Tenancy) and 890 (Strategy) passed. Skipped on SQLite: tests that
need PostgreSQL. Skipped on both: four tests that need an object store.

| Files that carry this part                       | Tests |
| ------------------------------------------------ | ----- |
| `Pl8x/ClientCommentTickAndAskTest` (new)         | 10    |
| `Pl8x/WaveProgressPictureTest`                   | 77    |
| `Pl8x/WaveProgressRouteTest`                     | 8     |
| `Pl8x/WaveProgressWavesTest`                     | 16    |
| `ClientAdPart2CanaryTest` (extended for C and E) | 4     |

Larastan on the whole backend with tests: no errors. Pint: passed. The migration, up, down, up on PostgreSQL 16, 17 and 18: clean, the same
schema before and after, 4 to 6 ms.

| Web                                                           | Result                                                                                                        |
| ------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------- |
| `apps/main` Vitest, folder by folder                          | green, but two tests of `appIconAssets.spec.ts`, which fail on this Mac with and without this work, not in CI |
| of these on the last code (`ad39dd3c`): editing, architecture | 339 and 1073 green                                                                                            |
| `apps/portal`, `client-view`, `api-client` Vitest             | 317, 163, 256 green                                                                                           |
| Types, lint, production builds of main and portal             | clean                                                                                                         |

Browser specs, Chromium, each file alone on its own PostgreSQL 16 database, all green:

| Spec                                                                           | Tests                      |
| ------------------------------------------------------------------------------ | -------------------------- |
| `pl8x-progress` (last code), `pl8-agency`                                      | 6, 8                       |
| `pl71` editor, admin, no workspace, walk fixes, mails                          | 3, 2, 4, 3, 1              |
| `pl72`, `pl73`                                                                 | 6, 7                       |
| portal `pl8`, `pl61`, `pl62`, `pl63`, `pl6x1`, `pl6x2`, the portal's own specs | 17, 16, 18, 19, 10, 13, 11 |
| portal `pl42` agency, portal, design, measure                                  | 5, 7, 7, 1                 |
| portal `pl51` agency, portal, section switch                                   | 35, 19, 1                  |

After `ad39dd3c`, a change of one component that only the Progress page draws, `pl8x-progress`, the two Vitest folders, types, lint and the
build of main were run again; the other specs and folders were not.

## The walk stack

`~/pl8-walk` was rebuilt from the seed twice with a throwaway password, started, photographed with `shoot-x.mjs` and stopped. The password's
file is deleted and no file of the walk folder or the scratch folder held it. One picture or more per item 1 to 6 and A to K, 21 in all:
every item was read as the right person. After `ad39dd3c` all were taken again; read again were the Progress pictures of wave l and
"Scripts Wave 1" and the client's page of C and E, the others not.

Seen there: the preview's video played; the client's page holds the comment the editor ticked and asked under, and neither the tick nor
the question. "Side by side" (B) cannot be seen on the seed: no wave has two creators with approved ads; `WALK.txt` says how to get there.

The pictures moved batches c and d, so **Pedram runs `./reseed.sh` with a password of his own before walking**.

## Not run, not read, not proven

- **CI** at the new tip: not waited for, by instruction. Not known when this was written.
- The agency (126) and creator (146) walk baselines: not run here, not re-recorded; they run in CI.
- PostgreSQL 17 and 18: only the migration. The suites of `apps/admin`: not touched, not run.
- The lines X1 to XK of `WALK.txt`: the pictures were taken at the same places, but the text was not walked line by line.
- Safari, Firefox, the light theme, a screen reader: not looked at. The portal at 390 was measured and its Home, Ads and Library pictures
  read.
- The 23 other languages: checked for keys and placeholders only.
- Pictures of browser specs that were taken and not read: the wave page and the Progress page in the states "no rounds", "one agency
  round", "two client rounds" at 1280 and "all approved"; the send dialog; batch b; the ad page of batch c before the question; the
  feedback list of c; the "newer version" page of d; batch f; the agency library at 1280; the older portal and PL-7 pictures.

## Open questions

1. **The agency cannot answer the editor's question in place.** It can write an internal comment while the batch waits for "Send to
   editor", or use the job's Questions. Should "Internal" get its own reply? (Tech-debt 198.)
2. **The bell for that question opens the job's review page**, which does not show the client's comments; from there "Open batch" leads to
   them. (Tech-debt 198.)
3. Should the preview become the client's real pages (about 2,000 lines to move)? (Tech-debt 199.)

## Breaches of the working rules

- One word in the new migration was changed with `sed`; the file was written again with the file tool afterwards.
- Break-reverts were made in sets and pairs, not one at a time (named in the break-reverts file).
- The PostgreSQL folder run was moved to the background by the app when a message arrived. It finished without an error and nothing else
  used its database. Vitest, builds and browser specs, each on other databases, ran during that time.
- Twice a command was refused by the repository's guard because a filter in it named the pattern of environment files (the second time
  in the check of the file list before the push). Neither ran; nothing was read.
- Locales were written by script (allowed), and the formatters (Pint, Prettier) wrote changed files.
- Three sign-in attempts as Anna failed while the picture script took an older code or hit the product's limit on codes; the script was
  corrected. Only the throwaway database was involved.
- The throwaway PostgreSQL 16 ran without `fsync`, for speed. The migration rehearsal does not depend on it.

## Addendum, the same day: the agency answers the editor (R.X.19), and the red CI run

Pedram answered open question 1 with "Yes, build it" and gave conditions. Open questions 1 and 2 above are closed by this part.

**PROD-DATA RISK: NONE. No migration was needed:** the answer is one more internal row under the client's comment, and the ids the bells
need are in their JSON. No flag, no command, no new route, no new kind of notification.

### The red CI run

CI run 49140759131 (`c9c2340d`) is **red**: "Backend (hermetic Pest + Pest on SQLite)" failed on one test, `WaveApiTest`, "B1: route table".
That test counts the routes under a wave and found 14, not 13: the Progress route of PL-8X (`wave-progress.show`). The route is guarded and
has its own tests (`WaveProgressRouteTest`: flag, roles, wall, writes nothing); only the count was not told. **Why it was missed:** the
Waves folder was not among the folders run before that push. Fixed in `bd7fcfb7`: the route is left out by its one exact name, so any
other new route still fails the pin. It was the only failed test of that job (7,104 others did not fail). When this was written the jobs
"Backend (Pest on PostgreSQL, whole suite)" and "E2E — main SPA" of that run had not finished; the first holds the same test.

### What was built

| Condition                       | What was done, and where                                                                                                                                                                                |
| ------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Two different actions           | "Reply to the brand" in the app's green; "Answer the editor · the client never sees this" as a framed blue button with the lock, inside the internal frame (`ClientBatchAdPage.vue`, `ReplyThread.vue`) |
| The box says who reads it       | Above the empty box: "Only <editor>, the editor, and your team read this. The client never sees it."                                                                                                    |
| Internal, to the editor only    | `EditingComments::reply()` stores it internal; the editor reads it under the question; no portal answer holds it                                                                                        |
| No client name to the editor    | Neither in the reply nor in the bell; the editor is not told of a batch either                                                                                                                          |
| The bell of a question          | Opens the batch's ad with the question in view and marked. Each client comment has its own bell                                                                                                         |
| The editor's bell for an answer | Opens the round on that ad and that comment                                                                                                                                                             |

Commits: `d8b4380a` backend and ruling, `0c47dadb` screens, texts and their tests, `bd7fcfb7` the waves pin; the commit with this text on top.

**A reading to confirm:** "Answer the editor" is offered only where the editor has asked. Under other client comments the agency sees
"Reply to the brand" alone; for a first word to the editor it has the Internal box and the note of "Send to editor".

### Checked

| What                                                                                             | Result                                                              |
| ------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------- |
| Editing, Portal, Audit, Erasure, Tenancy, Notifications, by file (275 files)                     | SQLite 2491 passed, PostgreSQL 16 at least 2544 passed; no red file |
| Waves, by file (22 files)                                                                        | SQLite 225, PostgreSQL 16 228 passed                                |
| Pint, Larastan; types of main, client-view and portal; lint of main and client-view              | clean (main: 14 lint warnings, no error)                            |
| Vitest: editing 346, notifications 570, architecture 1073, i18n 402, client-view 163, portal 317 | passed                                                              |
| Browser, each alone: `pl8-agency` 8, `pl8x-progress` 6, portal `pl8` 17                          | passed                                                              |
| Build of main                                                                                    | passed                                                              |
| Break-reverts B36 to B53                                                                         | all seen red (B37 at the second try)                                |

On PostgreSQL the script could not read the count of three green files, so 2544 is a lower bound. Tests that need an object store or
PostgreSQL are skipped where there is none.

Pictures read: the question after the bell, the empty box at 1600 and at 1280, the answered thread, the editor's round after the bell. The
first picture showed the box itself in the brand's green; it is blue now, with a check in the browser spec, and the picture at 1600 was
read again.

### Not run, not read, not proven

- CI at the new tip: not waited for, by instruction.
- The walk baselines (126 and 146) were not run here; in run 49140759131 both walk jobs are green. Browser specs of other sprints: not run.
- The 1280 picture after the blue box, and the other pictures the three specs took again: not read.
- The 23 other languages are machine-written by script and checked for keys and placeholders only.
- The line XL of `WALK.txt` was not walked on the walk stack; the browser spec does the same steps on its own data.
- Safari, Firefox, the light theme, a screen reader: not looked at.

### Breaches

- The breaks, and several small edits, were written by script instead of the file tool.
- `git stash` was used once to see the waves pin red without its fix; the change was put back at once.
- The Waves folder was not run before the earlier push (above).

## Second addendum, the same day: the other red job of run 49140759131

Read after the push of `f7546dba`. The run ended "cancelled": the new push cancels a run of the same branch that is still going, so its
job "Backend (Pest on PostgreSQL, whole suite)" has no result. "E2E — main SPA" had failed before that, on `pl8-agency.spec.ts`, test 2:
Anna pressed "Ads" and the page did not come. The PL-8X specs after it did not run there.

**Cause:** the test environment, not the product. That run was the first in CI to hold this spec. CI starts the portal's dev server cold;
it found new Vuetify modules at the first visit and reloaded the page, and the press was lost. The main and admin apps prevent this with
a list of modules bundled at the start; the portal had none. Here the cache was warm, so it was never seen. **Reproduced:** with the
portal's cache moved away it passed, only slower; with the process at background priority as well it failed on the same line with the
same error.

**Fix:** the same list in `apps/portal/vite.config.ts` (dev server only, the build does not use it), and the admin's guard test copied to
the portal: seen red with an empty list, 19 modules named, green with them. In the failing conditions again: `pl8-agency` 8 passed. Portal
spec with a cold cache: 17 passed. Portal: 321 unit tests, types, lint and build clean.

Not proven: the fix in CI. `f7546dba` does not hold it, so its run 49145297939 may go red on the same test.

## Third addendum, 2026-12-13: the last push and its CI run

The last push of this work is `e1f57f00`, after `f7546dba`. It holds the portal fix above. Its CI run **49146650287 is green: all ten jobs,
first attempt**. Two results were missing in CI since `b6a936ec`, and were read in the logs:

- "Backend (Pest on PostgreSQL, whole suite)": 7106 passed, 4 skipped, none failed. The four need a real file store
  (MinIO), which CI does not have: two of the multipart upload, two of the ad upload.
- "E2E — main SPA (Playwright)", step "Run Playwright tests (PL-8X wave progress)": 6 passed, no retry. The step before it, PL-8 agency side,
  where the cold portal server had made test 2 fail: 8 passed, no retry. So the portal fix is now proven in CI.

Still open: Pedram's re-check of the walk fixes (WALK.txt lines X1 to X6, XA to XL). It is the first part of the first PL-9 walk. PL-8X is pushed,
not closed, and not deployed; staging is deployed after PL-9 (Pedram, 2026-12-13).
