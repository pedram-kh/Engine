# PL-6.3 break-reverts (Stage 1)

Method: one mutation of the product code at a time, the gate's test run, the code put back (the harness writes the original file
back in a `finally`), and a clean run of the same test afterwards. SQLite for the gates; PostgreSQL 16 (`pl63_a_test`, throwaway) for
the lock proofs. "CAUGHT" means a named test turned red.

## What the first pass found (and what was done about it)

The first pass was honest and ugly: **6 of 18 mutations were NOT caught**, and **all 6 lock mutations were not caught either**.
Nothing was weakened; tests were added until each gate had teeth, or the mutation was shown to be a second layer:

| mutation                                                 | first pass                                                         | what it showed                                                                                                                                                                                                   | fix                                                                                                           |
| -------------------------------------------------------- | ------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------- |
| G1a one creator filter removed in `FootageContext`       | not caught                                                         | there are TWO creator filters (assignment, then brief). Either alone is enough, so removing one changes nothing. By design.                                                                                      | G1a2 removes BOTH: caught                                                                                     |
| G1c review ability opened to everybody                   | not caught                                                         | the tests used strangers who never get past the brand or wave check; the policy itself was never asked about a person of THIS agency without a role                                                              | new test: a member whose invitation was never accepted: the ability is false for her, three routes refuse her |
| G1b `Gate::authorize` removed from the review controller | not caught, **still not caught**                                   | the only person who has no role yet passes the brand and wave check is refused earlier by tenancy; the controller's Gate is a second layer that no request can reach alone. The ability itself is proven by G1c. | recorded, not hidden                                                                                          |
| G2c announced size not compared                          | not caught                                                         | the part-length check in the first step already refuses a wrong length; the final size comparison only matters for an object assembled by an earlier try                                                         | new test: an object assembled earlier with another size: caught                                               |
| G5 normal campaign reads the flag                        | not caught                                                         | the test sent empty bodies, so the request stopped at validation before reaching the wave check; it never tested what it claimed for the three draft routes                                                      | test now sends valid bodies for init, complete and submit: caught                                             |
| all lock removals (L1 to L6)                             | not caught, even with every `lockForUpdate` of `Footage/*` removed | the four RACE tests are not sensitive: the wave lock, the one-open-upload unique index and plain write-locking cover the window, and a race passes by luck                                                       | new HOLD proofs h1 to h5 (below). The races stay as an extra.                                                 |

**A seventh finding came from CI, not from me:** the "no signed link in any log, audit row, notification or stored row" test used `->not->toContain($link, $table)`; Pest reads the second argument as another needle, so the audit, notification and row checks could never fail (the repository's own `NoVacuousNegationsTest` caught it on the first CI run). It is rewritten as one negation per value, and N1 below proves it can fail.

## Gates, after the fixes

| id   | mutation                                                                                        | result                                                                              |
| ---- | ----------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------- |
| G1a2 | both creator filters removed in `FootageContext` (another creator reaches a foreign assignment) | CAUGHT: `G1: another creator can never start, read, send parts of, finish...`       |
| G1c  | `reviewFootage` returns true                                                                    | CAUGHT: `G1: a member of the SAME agency whose invitation was never accepted...`    |
| G1b  | `Gate::authorize('reviewFootage')` removed from the controller                                  | NOT CAUGHT alone (second layer, see above)                                          |
| G2a  | 2 GB limit multiplied by 10                                                                     | CAUGHT: `G2: 2 GB exactly is accepted... 2 GB + 1 byte is refused...`               |
| G2b  | sniffer result ignored (bytes not checked)                                                      | CAUGHT: 4 tests (`G2: bytes that are not a video...` x3, `G4: replacing a clip...`) |
| G2c  | announced size not compared at the end                                                          | CAUGHT: `G2: an object that was assembled by an earlier try...`                     |
| G2d  | declared type not checked                                                                       | CAUGHT: `G2: the declared type is a first filter only...`                           |
| G4a  | the replaced clip's old object is never deleted                                                 | CAUGHT: `G4: replacing a clip deletes the old object only AFTER...`                 |
| G4b  | the old object is deleted BEFORE the new one is whole                                           | CAUGHT: same test                                                                   |
| G4c  | the sweeper ignores expired uploads                                                             | CAUGHT: `G4: an abandoned upload (seven days without a part)...`                    |
| G5   | a normal campaign's draft call reads the hand-off flag                                          | CAUGHT: `G5: a NORMAL campaign makes no Pennant read...`                            |
| G6a  | creator footage routes open with the flag off                                                   | CAUGHT: `G6: with the hand-off flag off every footage route is a 404`               |
| G6b  | agency footage routes open with the flag off                                                    | CAUGHT: same test                                                                   |
| G7a  | wave creator not refused on the old draft form                                                  | CAUGHT: `G7: the old draft form...`                                                 |
| G7b  | normal campaign refused too                                                                     | CAUGHT: same test                                                                   |
| D1   | "date passed" fires although footage is submitted                                               | CAUGHT: `"date passed" says nothing when the footage was submitted...`              |
| D2   | decline allowed after the footage is submitted                                                  | CAUGHT: `decline: refused plainly once the footage is submitted`                    |
| E1   | erasure leaves "what I actually said"                                                           | CAUGHT: `erasure KEEPS the footage rows and objects and scrubs...`                  |
| E2   | erasure leaves the file names                                                                   | CAUGHT: same test                                                                   |

| N1 | the signed link is written into the download audit row | CAUGHT: `no signed link is ever written to the log, the audit table, a notification or a stored row` |

| W1 | the walk freezes the global node `Date` again (the 2^31 ms time bomb) | CAUGHT: `walk-clock.spec.ts` "the global Date stays the real clock" (expected 1794222000000 to be >= 1796396967760) |

## Carry-over row 109 (API part)

| id    | mutation                                                                                  | result                                                                              |
| ----- | ----------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------- |
| R109a | the row ignores the direct conversation's last message                                    | CAUGHT: 2 tests in `UntoldRollupTest`                                               |
| R109b | the direct-conversation query loses its agency scope (another agency's thread would show) | CAUGHT: `another agency's direct conversation with the same creator is never shown` |

## Lock proofs (PostgreSQL 16, two real connections, `tests/Support/LockProof.php`)

Each HOLD proof keeps one row locked (or changed and uncommitted) on the test connection while a child process runs the real service
call; it must still be waiting after 3 seconds and must go through (or see the other transaction's result) after the commit.

| proof                 | what is held                                            | mutation                                                                       | result                                                                                       |
| --------------------- | ------------------------------------------------------- | ------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------- |
| h1 start an upload    | the brief row                                           | brief lock removed in `FootageContext::lockedBrief`                            | CAUGHT by h1                                                                                 |
| h2 finish an upload   | the brief row                                           | (same lock; the finish also waits at its commit step, so h2 is a second guard) | not the one that catches H1                                                                  |
| h2b finish vs approve | the slot row, **changed and uncommitted by an approve** | slot locks removed in `FootageCompleter` (begin and commit)                    | CAUGHT by h2b: without the lock the finish reads the old state and replaces an approved clip |
| h3 submit             | the creator's wave slot                                 | wave-creator lock removed in `FootageSubmitService`                            | CAUGHT by h3                                                                                 |
| h4 approve            | the brief row                                           | brief lock removed in `FootageReviewService`                                   | CAUGHT by h4                                                                                 |
| h5 Send update        | the footage submission row                              | submission lock removed in `FootageSubmissions::lockedFor`                     | CAUGHT by h5                                                                                 |

The four RACE proofs (f1 to f4: two uploads to one slot, submit while a part is in flight, approve while re-uploading, Send update while
uploading) run and pass, but removing every footage lock does not turn them red. They are kept as end-state checks (one open upload, no
open clip on a retired slot, nothing deleted), not as proof of the locks. The HOLD proofs are the proof.
A plain HOLD on a row also blocks the later write, so a HOLD alone cannot tell "explicit lock" from "the write waits"; h2b is built so it
can (the holder's change must be SEEN by the child).

## Walk fixes (2026-12-05)

Each row: the one-line mutation, the test that must go red, and the result. After each mutation the file was put back and the same test re-run green (driver: a script that saves the file, mutates, runs, restores in a `finally`, runs again). Pest on SQLite, Vitest by file, Playwright `pl63` with `-g A7`.

| id      | item | mutation                                                                           | test                                                            | result                                                            |
| ------- | ---- | ---------------------------------------------------------------------------------- | --------------------------------------------------------------- | ----------------------------------------------------------------- |
| R63-A2  | A2   | the start of an upload no longer refuses an unacknowledged brief                   | `Pl63WalkFixesTest` (acknowledgement)                           | CAUGHT: "Failed asserting that 201 is identical to 409"           |
| R63-A2u | A2   | slots are never closed on the page (`closed: false`)                               | `CreatorBriefPage.spec.ts`                                      | CAUGHT: 1 failed                                                  |
| R63-A8  | A8   | the "editing has started" check removed from the re-film                           | `Pl63WalkFixesTest` (editing)                                   | CAUGHT: "Failed asserting that 200 is identical to 409"           |
| R63-A6s | A6   | the `review` ids dropped from the card's `wave_handoff` node                       | `Pl62WalkFixesF3Test`                                           | CAUGHT: error (the key is read), reverted green                   |
| R63-A1  | A1   | every script group opens (`:default-open="true"`)                                  | `CreatorBriefPage.spec.ts`                                      | CAUGHT: 1 failed                                                  |
| R63-A3  | A3   | "Saved" is never shown (status stays "Saving")                                     | `CreatorBriefPage.spec.ts`                                      | CAUGHT: 1 failed                                                  |
| R63-A4  | A4   | the web page says "app" too                                                        | `CreatorBriefPage.spec.ts`                                      | CAUGHT: 1 failed                                                  |
| R63-A5  | A5   | a locked changed slot shows "Check that it still fits"                             | `CreatorBriefPage.spec.ts`                                      | CAUGHT: 1 failed                                                  |
| R63-A6a | A6   | the drawer draws the Drafts tab for a wave creator                                 | `BoardCardDrawer.spec.ts` (new test)                            | CAUGHT: 1 failed (a first pass found NO test: the test was added) |
| R63-A6b | A6   | the campaign page draws the Drafts tab on a wave campaign                          | `CampaignDetailPage.spec.ts` (new test and an old test changed) | CAUGHT: 2 failed (a first pass found NO test: the test was added) |
| R63-A7p | A7   | a playing clip is not stopped when its section leaves the list                     | `FootageReviewDialog.spec.ts`                                   | CAUGHT: 1 failed                                                  |
| R63-A7s | A7   | `flex: 0 0 90vh` taken off the dialog card (size follows the content)              | Playwright A7 ("one size under every filter")                   | CAUGHT: "filter amended" (172 px against 810 px)                  |
| R63-A7b | A7   | the dialog body's `flex: 0 0 auto` becomes `flex-shrink: 0` (banner basis of zero) | Playwright A7 (banner height)                                   | CAUGHT: banner height 18, expected more than 30                   |
| R63-A9  | A9   | the English "campaign_work" label reads "Working on another campaign"              | `pl63WalkWording.spec.ts`                                       | CAUGHT: 1 failed                                                  |
| R63-A10 | A10  | Dana's brief is not acknowledged in the seed                                       | `Pl63WalkSeederTest`                                            | CAUGHT: `FootageRefused` and a failed test                        |

The clock (film-by and upload-by "date passed", once each) is covered by the Playwright clock test and by the existing sweeper tests of PL-6.2 and S7; it was not mutated again here.

## Not mutation-tested

- The MinIO contract test (local only: no store in CI).
- The client-person case: the portal session is a separate guard and was not exercised on these routes (the routes sit behind the
  agency guard; the tests use signed-out, another agency, a creator, an unrelated user, and a member without an accepted role).
