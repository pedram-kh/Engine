# PL-3.3 — break-reverts

Each gate is broken on purpose, the test is seen to fail, and the break is reverted. Database: sqlite `:memory:` unless stated.

## S0 — ruling 7 (no read writes)

| Gate                                                                                                 | Break                                                             | Result                                                                                                                       |
| ---------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| `GetsNeverWriteTest` (no GET under the waves routes writes; unprovisioned wave and out-of-line wave) | `WaveTrackerController::show` calls `provisioner->ensure()` again | FAILED: GET `.../tracker` wrote `insert into "wave_steps"` and `update "waves" set "steps_provisioned_at"`. Reverted; green. |

## S2 — script status (G5), `ScriptStatusTest`

| Break                                                          | Result                                                                   |
| -------------------------------------------------------------- | ------------------------------------------------------------------------ |
| `ScriptStatusService::apply` bumps `revision` on a status move | FAILED (the "status move does not move revision" test). Reverted; green. |
| allow Draft to Draft in the manual table                       | FAILED (refused moves test). Reverted; green.                            |
| ignore `expected_from` (`if (false)`)                          | FAILED (409 test). Reverted; green.                                      |

## S3 — versions

- `ScriptImages::purge` ignores `stillReferenced` (deletes shared objects with the live image) → `ScriptVersionsTest` G4 fails (version image no longer streams). Reverted.

## S4 — decisions

- `ScriptDecisionService` moves the status on any version (not only the latest) → `ScriptDecisionTest` fails. Reverted.
- `decideScripts` returns true for every agency role → the staff-refused test fails. Reverted.

## S5 — notes per script

- The thread query ignores `script_id` (script and market threads merge) → `ScriptNotesTest` fails. Reverted.

## S6 — step state and tracker rows

- `WaveScriptStepState::market` ignores creators without a script (ruling 4) → `ScriptStepStateTest` fails. Reverted.
- `ScriptGuard::transaction` passes no steps to the tracker choke point → 3 tests fail (rows never follow). Reverted.

## S7 — the listener

- Sprint-flag guard removed (`if (false)`) → L1 and L7 fail (queries run, row written with the flag off). Reverted.
- Board move on accept removed → BR1 and L-tests fail. Reverted.
- Note: the tracker reconcile call inside the listener is also covered by the guard's own before/after sync for system rows, so removing only that call does not fail a test; it is kept for hand-set rows (catch-up semantics). Recorded as a known redundancy.

## S8 — board script progress

- `WaveScriptProgress::remember` removed from `BoardResource` → 2 of 3 tests in `ScriptProgressBoardTest` fail (no `scripts_progress`, one-query count). Reverted.

## S9 — copy from a previous wave (`WaveCopyTest`)

| Break                                                                  | Result                                               |
| ---------------------------------------------------------------------- | ---------------------------------------------------- |
| `WaveCopyService`: concept keeps the source status instead of Awaiting | 1 failed (decisions never travel)                    |
| `WaveCopyService`: target image key = source key                       | 2 failed (key sets must not intersect; independence) |
| `WaveCopyService`: matrix cell keeps the OLD usp id                    | 5 failed (parents must be in the new wave)           |
| `CopyWaveImages`: `source_missing` reported as `copy_failed`           | 1 failed (clean partial result names the cause)      |

## S10 — copy payloads and routes (`WaveCopyTest`)

The three copy routes are in `StrategyFixtures::routeTable()`, so `StrategyFlagGatesTest` (flag off = 404, writes nothing, audits nothing) and the route-count pin cover them. Break-revert: removing a route from the table fails K1/K2 on the count (42 vs 39 was the failure seen before the table was updated).

## S12 — remaining gates

| Gate                                                                    | Test                                                             | Break-revert                                                                                                             | Result             |
| ----------------------------------------------------------------------- | ---------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------ | ------------------ |
| G9 erasure scrubs decision note and comment, keeps scripts and versions | `Erasure/WaveScriptDecisionErasureTest`                          | registry selection `note,comment` cut to `note`                                                                          | 1 failed           |
| Ruling 6 carry-over and archive keep versions and shared objects        | `ScriptsSlotTest` (PL-3.3 ruling 6)                              | covered by the S3 break (`ScriptImages::stillReferenced` returning nothing fails G4 and this test shares its purge path) | see S3             |
| G10/G14/G16                                                             | `ScriptsGatesTest`, `StrategyFlagGatesTest`, `ScriptsSourceTest` | skip a route gate / write a status outside the sync                                                                      | recorded in S3, S7 |

## Part 0 — the reconcile is a queued job (`CreatorsBoardAndListenerTest` L10)

| Break                                                  | Result                                                                                                                                                                                                                   |
| ------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Listener runs the job inline instead of dispatching it | 1 failed (L10: the request must only queue)                                                                                                                                                                              |
| Job drops its own flag check                           | 0 failed: a KNOWN REDUNDANCY, `StrategyTrackerSync::reconcile` filters the creators step itself when the sprint flag is off (same as the earlier listener note). The check stays so the board-card move is also skipped. |

## Stage 2, Part 1 — script status, versions and the decision (`ScriptReview.spec.ts`)

Each break was made in the source, the spec run, and the file restored. All eight failed the spec.

| Break                                                                   | Failed                                                         |
| ----------------------------------------------------------------------- | -------------------------------------------------------------- |
| `ScriptStatusBar`: staff may record a decision (`canDecide &&` dropped) | 1 (decision offered to admin and manager, never to staff)      |
| Editor: Send goes straight to the send call, no confirmation            | 4 (asks first; "Send new version"; refusal; quick reopen)      |
| `sendKind` always "send"                                                | 1 (after a version exists the action reads "Send new version") |
| Decision payload without `expected_latest_number`                       | 2                                                              |
| Archive text names versions for every script                            | 1                                                              |
| Rail "edited" marker removed                                            | 1                                                              |
| "Changed since" ignores the audio text                                  | 1 (read-only version with marks)                               |
| Status move sends the target as `expected_from`                         | 1                                                              |

Not covered by a test (said plainly): the send flushes the editor's unsaved blocks first; this is read on the walk, not pinned.

## Stage 2, Part 2 — notes per script (`ScriptNotes.spec.ts`)

| Break                                                      | Failed                                                                                                                      |
| ---------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------- |
| `NotesThread` does not send the script when it adds a note | 1 (adding writes to the script, not the market)                                                                             |
| `NotesThread` does not send the script when it reads       | 2 (each panel reads its own thread)                                                                                         |
| Draft not cleared when another script opens                | 1                                                                                                                           |
| Panel `:key` per script removed                            | 0: a KNOWN REDUNDANCY (the thread watches `script`, the draft is cleared by the watcher); the key is kept as a second guard |

## Stage 2, Part 3 — connecting up

| Break                                                               | Failed                                                                                                               |
| ------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| Board card draws the progress line without `scripts_progress`       | 1 (absent adds no node)                                                                                              |
| "Set by hand" marker drawn for every manual row (not only strategy) | 1 (system rows and the beyond case show none)                                                                        |
| Stepper hint computed with the flag off                             | 0: a KNOWN REDUNDANCY (the hint list sits in the flag-on branch of the template; the computed guard is a second one) |

## Stage 2, Part 4 — copy from a previous wave (`WaveCopy.spec.ts`, `WaveDetailPage.spec.ts`)

| Break                                                        | Failed                        |
| ------------------------------------------------------------ | ----------------------------- |
| Copy block drawn without the `offerCopy` prop (strategy off) | 1 (no node with the flag off) |
| Concepts tick not sent (`concepts` always false)             | 1                             |
| Preview counts every source market, not only matched codes   | 1                             |
| Retry does not call the server                               | 1                             |
| No re-read while pictures copy                               | 1                             |
| "Copied from" shown with strategy off                        | 1                             |
| Never-copied sentence removed                                | 1                             |

## Close-out: the listener and the queued job (`CreatorsBoardAndListenerTest`, sqlite)

Every row: the line was broken, the file was run, the tests named failed, the line was restored.

| Condition                                                        | Break                                           | Failed                       |
| ---------------------------------------------------------------- | ----------------------------------------------- | ---------------------------- |
| 1. Flag read first, nothing runs with any flag off               | flag check replaced by `false`                  | L1, L2, L11                  |
| 2. One indexed read, a normal campaign stops there               | early return for "no wave" removed              | L13                          |
| 3. Acts on every event, not only the accept                      | listener returns unless the event is the accept | L6                           |
| 4. Deferred until the campaign transaction commits               | `DB::afterCommit` replaced by an immediate call | L4, L12                      |
| 5. Catches every Throwable; the campaign action is never changed | inner catch rethrows                            | L3, L8                       |
| 6. Needs no agency tenancy context                               | the job aborts without a context                | L5, L6, L10, L10b, L15       |
| Job re-reads the flag when it runs, and then touches nothing     | flag check removed from the job                 | L10b (now counts queries: 0) |
| Job bounded                                                      | `tries` 3 to 0 (forever)                        | L14                          |
| Job bounded                                                      | `backoff` emptied                               | L14                          |
| A final failure reports, ids only                                | `failed()` reports nothing                      | L14                          |

New tests: L11 (no dispatch with any flag off, for a campaign a wave uses), L12 (nothing queued inside the open transaction, queued once after commit, four integers and a boolean only), L13 (normal campaign: no job, exactly one read), L14 (3 tries, backoff `[5, 30]`, timeout 60, default queue, ids-only report with a hostile message that must not appear), L15 (the job works with no tenancy context). L10b was strengthened from "the row did not change" to "zero queries".

## Close-out: fix prompt and colour

| Break                                                                       | Failed                                         |
| --------------------------------------------------------------------------- | ---------------------------------------------- |
| `statusTone('changes_requested')` set to info (colour of Changes requested) | `every status has a tone`, rail and pill test  |
| Walk seed: the long line cut to 2 repeats (`Pl33WalkSeedersTest` S6)        | S6                                             |
| Banner shown while a version waits                                          | ScriptReview "no banner while a version waits" |
| Newest answer picked wrongly                                                | ScriptReview "newest answer wins"              |
| Rail text class removed                                                     | ScriptReview rail test                         |
| Banner comment line removed                                                 | ScriptReview banner test                       |
| Estimate threshold 1.1 to 1.5                                               | `estimateTooLong` unit test                    |
| Copied-wave subtitle taken from the source name                             | StrategyPage copied-wave test                  |
| `wave-campaign` class removed from the campaign cell                        | WaveDetailPage structure test                  |
| Language copy disabled (source wave id swapped)                             | WaveCopyTest FIX 5                             |
