# PL-7.3 — break-reverts (Stage 1, backend)

Branch `pl`, 2026-12-09. Every break was made on the committed code (tip `50e538a6`), one at a time, by a script that replaced one
exact text (each replacement had to occur exactly once, or the break was not made), ran the named test, restored the file with
`git checkout --` and checked that `git status --short` was empty. Every row below ended "restored, tree clean".

Databases: SQLite `:memory:`; PostgreSQL `pl73_test` on the throwaway containers `pl73-pg16` (16.15, port 55536) and `pl73-pg18`
(18.7, port 55538). Command: `php -d memory_limit=1G vendor/bin/pest <file> --filter=<words>`.

## Gates (rules of the code)

| #   | Broken                                                                     | Test (file, filter)                                        | Database         | Result while broken                                                  |
| --- | -------------------------------------------------------------------------- | ---------------------------------------------------------- | ---------------- | -------------------------------------------------------------------- |
| G1  | 21 shapes allowed (`MAX_SHAPES` 20 → 21)                                   | ReviewCommentsTest, "drawing refusal"                      | SQLite           | **first run GREEN** — see note 1; after the fix: 1 failed, 19 passed |
| G2  | a sixth colour allowed                                                     | ReviewCommentsTest, "drawing refusal"                      | SQLite           | 1 failed, 19 passed                                                  |
| G3  | a point up to 2 allowed (must be 0..1)                                     | ReviewCommentsTest, "drawing refusal"                      | SQLite           | 1 failed, 19 passed                                                  |
| G4  | a time 1 ms past the end allowed                                           | ReviewCommentsTest, "reported length"                      | SQLite           | 1 failed                                                             |
| G5  | the cap of 1000 comments per version off by one                            | ReviewCommentsTest, "1000 comments"                        | SQLite           | 1 failed                                                             |
| G6  | the double-click guard (`request_id`) gone                                 | ReviewCommentsTest, "double click"                         | SQLite           | 1 failed                                                             |
| G7  | anyone may tick a comment done                                             | ReviewCommentsTest, "ticks a comment"                      | SQLite           | 1 failed                                                             |
| G8  | comments allowed on an approved ad                                         | ReviewCommentsTest, "approved ad"                          | SQLite           | 1 failed                                                             |
| G9  | comments allowed on an older version                                       | ReviewCommentsTest, "own comments"                         | SQLite           | 1 failed                                                             |
| G10 | the team check gone from decisions (an editor decides)                     | ReviewDecisionsAndRoundsTest, "cannot decide"              | SQLite           | 1 failed                                                             |
| G11 | a decision naming an old version accepted                                  | ReviewDecisionsAndRoundsTest, "no longer the newest"       | SQLite           | 1 failed                                                             |
| G12 | a second decision on a decided ad accepted                                 | ReviewDecisionsAndRoundsTest, "approve names the version"  | SQLite           | 1 failed                                                             |
| G13 | changes asked with no note and no comment                                  | ReviewDecisionsAndRoundsTest, "needs a note"               | SQLite           | 1 failed                                                             |
| G14 | resubmit with an ad not fixed                                              | ReviewDecisionsAndRoundsTest, "resubmit: refused"          | SQLite           | 1 failed                                                             |
| G15 | another person resubmits (editor checks gone)                              | ReviewDecisionsAndRoundsTest, "resubmit: refused"          | SQLite           | 1 failed                                                             |
| G16 | an ask with a round open opens another                                     | ReviewDecisionsAndRoundsTest, "opens round 1"              | SQLite           | 1 failed                                                             |
| G17 | a job whose ads are all approved stays in review                           | ReviewDecisionsAndRoundsTest, "every ad approved"          | SQLite           | 1 failed                                                             |
| G18 | tech-debt 150: Send update does not sync a job past editing                | ReviewDecisionsAndRoundsTest, "new hook sent after submit" | SQLite           | 1 failed                                                             |
| G19 | the changes-requested mail on every ask (not once per round)               | ReviewDecisionsAndRoundsTest, "one mail per round"         | SQLite           | 1 failed                                                             |
| G20 | the mail ignores the editor's mail preference                              | ReviewDecisionsAndRoundsTest, "preference"                 | SQLite           | 1 failed                                                             |
| G21 | the Finnish mail button string removed                                     | ReviewDecisionsAndRoundsTest, "24 locales"                 | SQLite           | 1 failed                                                             |
| G22 | the comment text written into the audit row                                | ReviewCommentsTest, "audit row of a comment"               | SQLite           | 1 failed                                                             |
| G23 | the note text written into the audit row                                   | ReviewDecisionsAndRoundsTest, "audit rows of decisions"    | SQLite           | 1 failed                                                             |
| G24 | `editing.ads.approve` taken off the editor wall's allowed list             | EditorWallSweepTest (whole file)                           | SQLite           | 2 failed, 1 passed                                                   |
| G25 | the flag check gone from the review controller                             | EditingFlagOffTest, "flag off every one"                   | SQLite           | 1 failed                                                             |
| G26 | `editing_comments` missing from the erasure registry                       | the whole Erasure folder                                   | SQLite           | 1 failed, 1 skipped, 340 passed                                      |
| G27 | the "works on this job" check gone from the review read                    | ReviewErasureAndAccessTest, "another job"                  | SQLite           | 1 failed                                                             |
| G28 | the comment rate limit gone from the route                                 | ReviewCommentsTest, "rate limit"                           | SQLite           | 1 failed                                                             |
| G29 | the comment length CHECK widened to 3000 in the migration                  | ReviewSchemaChecksTest, "editing_comments"                 | `pl73_test` PG16 | 1 failed                                                             |
| G30 | the "one open round per job" partial unique index widened to (job, number) | ReviewSchemaChecksTest, "editing_rounds"                   | `pl73_test` PG16 | 1 failed                                                             |

**Note 1 (G1).** The first run stayed green: the test built "too many shapes" from `EditingDrawing::MAX_SHAPES + 1`, so it moved with
the constant. Fixed in `50e538a6`: the limits in `ReviewCommentsTest.php` are written as numbers (20 shapes, 500 pen points, 1000
comments, 1000 ms past the end). G1 run again after the fix: red.

## Proofs (two connections, PostgreSQL 16 and 18)

| #       | Broken                                                                                 | Proof | PG16                | PG18                |
| ------- | -------------------------------------------------------------------------------------- | ----- | ------------------- | ------------------- |
| P1      | the decision takes no job lock and no ad lock                                          | B2    | 1 failed            | 1 failed            |
| P2      | the held comment takes no job, round or ad lock                                        | B5    | **GREEN** (note 2)  | **GREEN** (note 2)  |
| P3      | the waiting comment takes no lock at all (job, round, ad, version)                     | B4    | **GREEN** (note 2)  | **GREEN** (note 2)  |
| P9/P10  | no lock on the comment side AND no job or ads lock in the resubmit                     | B4/B5 | **GREEN** (note 2)  | **GREEN** (note 2)  |
| P11/P12 | as P9/P10, and the ads lock inside `EditingAds::sync` gone too (no row lock left)      | B4/B5 | 1 failed / 1 failed | 1 failed / 1 failed |
| P4      | outcome: a comment accepted only while changes are requested (not once back in review) | B4    | 1 failed            | 1 failed            |
| P5      | B3: a decision accepted on the version watched after a newer one finished              | B3    | 1 failed            | 1 failed            |
| P6      | B6: resubmit with an ad not fixed                                                      | B6    | 1 failed            | 1 failed            |
| P7      | B7: an ask after the resubmit opens no round                                           | B7    | 1 failed            | 1 failed            |
| P8      | B8: Send update does not sync a job past editing                                       | B8    | 1 failed            | 1 failed            |

**Note 2 (B4, B5).** Taking away the locks of one side did not make the other side stop waiting. The reason, proved by P9 to P12:
a comment row has foreign keys to the job, the ad, the version and the round, and PostgreSQL takes a key-share lock on each of those
rows when the comment is inserted. That key-share lock collides with any `FOR UPDATE` the other side holds on the same row, and the
resubmit holds two on the ads (its own list and the one inside `EditingAds::sync`). Only with every row lock on both sides gone did
B4 and B5 go red. So B4 and B5 prove that a comment and a resubmit are serialised and what the outcome is (P4 shows the outcome is
checked); they do not prove which one lock does it. The job-lock-first order is proved by B2 (P1 red).

Two earlier attempts at P2 are in the run log and do not count: the first anchor matched twice (the comment's ad lock appears in
`create` and in `remove`), so the break was not made ("ANCHOR NOT FOUND"); the second took fewer locks than the row above says.

## Not broken

- B1 (race of two decisions), B9 (Send update holds, an approval waits): not broken on their own; B1's outcome rule is G12, B9's lock
  is the same job lock as P1.
- The PostgreSQL CHECKs other than G29 and G30 (each has a refusal with a valid row as control in `ReviewSchemaChecksTest`; not broken
  one by one).
- Lock proofs on PostgreSQL 17: not run.

# PL-7.3 — break-reverts (Stage 2, screens)

Branch `pl`, 2026-12-09. Each break was made on the working code, one at a time; the named test was run and went red; the file was
restored (by `git checkout --` or from a copy taken just before the break) and the test run again green; `git status` checked.
Vitest in `apps/main`; Pest on SQLite `:memory:`; Playwright on `pl73_e2e` (`pl73-walk-pg17`).

| #        | Broken                                                                   | Test                                                                                              | Result while broken                        |
| -------- | ------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------- | ------------------------------------------ |
| BR-S2-1  | `reviewMath.changesBlocked`: `commentsOnVersion === 0` → `>= 0`          | `reviewMath.spec` (empty note allowed with a comment), `AgencyReviewPage.spec` (positive control) | 2 failed of 51                             |
| BR-S2-2  | `DecisionPanel`: the `editing.version_changed` code renamed              | `AgencyReviewPage.spec` "a newer version arrived meanwhile"                                       | 1 failed of 22                             |
| BR-S2-3  | `reviewMath.toPicture` measured against the box, not the picture         | `reviewMath.spec` (1600-wide round trip; click in the black bar)                                  | 2 failed of 31                             |
| —        | `EditingJobReader` without `slot`                                        | `ReviewStage2ReadsTest`                                                                           | red (SQLite and PG16)                      |
| BR-S2-4  | `EditorRevisionPage` Resubmit `:disabled` without `!rev.can.resubmit`    | `EditorRevisionPage.spec` "Resubmit is disabled with the reason…"                                 | 1 failed                                   |
| BR-S2-5  | `EditorJobsPage.rowLink` state compared to a state that never occurs     | `EditorJobsPage.spec` "PL-7.3 row link"                                                           | 1 failed                                   |
| BR-S2-6  | `DeliverablesView` ready-later line `v-if` forced true                   | `WaveDeliverablesPage.spec` (ready line control)                                                  | 1 failed                                   |
| BR-S2-7  | `AgencyReviewPage.adLabel` back to the API's `position` (counted from 0) | `AgencyReviewPage.spec` "walk fix: ads are numbered … from 1"                                     | 1 failed of 24                             |
| BR-S2-8  | `ReviewPlayer.onMeta` no longer applies the kept seek                    | `AgencyReviewPage.spec` "walk fix: a comment clicked before the video has loaded…"                | 1 failed of 24                             |
| BR-S2-9  | `CommentList.onItemClick` without the `jump` emit                        | `EditorRevisionPage.spec` "walk fix: clicking a comment anywhere…"                                | 1 failed of 10                             |
| BR-S2-10 | `Pl73WalkSeeder`: Edna's tick (`/done`) skipped                          | `Pl73WalkSeederTest` "seeds the review states…"                                                   | failed: "0 is identical to 1" (done count) |
| BR-S2-11 | `CommentList.onItemClick` without the `jump` emit                        | Playwright `pl73-review.spec.ts` test 1 (`-g "drawn comment"`)                                    | 1 failed (`review-time` not `0:02.0`)      |

A first try at BR-S2-10 (Dana's hook change skipped) went red by an exception in the next seeder step (`HandoffRefused`), not by the
assertion; it does not count, and the tick break above was made instead.

Not broken (Stage 2): the three style-only fixes of `27ff1c7a` (no Vitest can see them; checked in the browser); the flag-off pins
(existing `it.each` over the routes, extended, not broken one by one); the drawing tools' 20-shape cap; the Playwright spec's other
three tests.
