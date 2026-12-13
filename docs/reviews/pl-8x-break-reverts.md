# PL-8X the wave Progress view — break-reverts (2026-12-13)

Each gate was broken in the product code by a script that replaced one exact piece of text (it stops if the text is not there exactly
once), the named test was run in a clean shell, the file was put back with `git checkout -- <file>`, and `git status --porcelain` was
checked to be empty before the next break. This is a shell edit, not the file tools: listed as a breach in `pl-8x-review.md`.

Backend runs on SQLite in memory. Screens with Vitest. B31 to B34 in Playwright Chromium on a throwaway PostgreSQL 16 database each.
Tests: `Picture`, `Route`, `Waves` = `WaveProgressPictureTest`, `WaveProgressRouteTest`, `WaveProgressWavesTest`.

## Backend

| #    | What was broken                                                         | Test seen red                                 | Result                                                                        |
| ---- | ----------------------------------------------------------------------- | --------------------------------------------- | ----------------------------------------------------------------------------- |
| B1   | A creator who declined counts as any other                              | `Waves` (1 of 14)                             | red, restored                                                                 |
| B2   | A job whose script left the brief still counts                          | none: **GREEN**. A real gap                   | test added (`d76f0f47`); the same break: `Waves` (1 of 15) red                |
| B3   | An ad sent back for the client no longer counts as passed by the agency | `Picture` (1), `Waves` (1)                    | red, restored                                                                 |
| B4   | Amber goes to every unfinished step, not only the first                 | `Picture` (2), `Waves` (7)                    | red, restored                                                                 |
| B5   | R2: no "still here" line                                                | `Picture` (4), `Waves` (2)                    | red, restored                                                                 |
| B6   | R8: a script change draws a curve                                       | `Picture` (1), `Waves` (1)                    | red, restored                                                                 |
| B7   | R8: the "hook words changed" line is gone                               | `Waves` (1)                                   | red, restored. `Picture` stayed green: the line is tested on a real wave only |
| B8   | Agency review reads as done while an agency round is open               | none: **GREEN**. A real gap                   | test added (`d76f0f47`); the same break: `Picture` (1 of 53) red              |
| B9   | A withdrawn batch is read                                               | `Waves` (1)                                   | red, restored                                                                 |
| B10  | R5: the flag is not checked                                             | `Route` (1 of 8)                              | red, restored                                                                 |
| B11  | The role is not checked in the controller                               | `Route` (1), **only by the query count**      | red, restored; see the note                                                   |
| B12  | The brand is looked up outside the agency                               | none: **GREEN**                               | not a gap: the wave is looked up inside the agency as well, so nothing opens  |
| B12b | Brand AND wave are looked up outside the agency                         | `Route` (1)                                   | red, restored                                                                 |
| B13  | The wave is looked up outside the brand                                 | `Route` (1)                                   | red, restored                                                                 |
| B14  | Staff are told to do what only an admin or a manager does               | `Route` (2)                                   | red, restored                                                                 |
| B15  | The route is classed as open to an editor                               | `EditorWallRouteClassificationTest` (1 of 30) | red, restored                                                                 |
| B16  | One query per creator for the names                                     | `Route`, the query count (1)                  | red, restored                                                                 |
| B30  | The ads are read one job at a time                                      | `Route`, the query count (1)                  | red, restored                                                                 |

**B11.** With the controller's own role check gone, an editor is still refused: the wall answers first. No test sees an editor get
through, because none does. The query count notices only that a query is missing. The check is a second lock on one door, and it is
said here that the tests cannot show it working alone.

## Screens (Vitest)

| #   | What was broken                                   | Test seen red                                          | Result                                                          |
| --- | ------------------------------------------------- | ------------------------------------------------------ | --------------------------------------------------------------- |
| B17 | R9: an open round may fold                        | `progressCurves.spec` (2)                              | red, restored                                                   |
| B18 | R9: six curves instead of five                    | `progressCurves.spec` (3), `WaveProgressPage.spec` (2) | red, restored                                                   |
| B19 | The client curves are not moved clear of the "i"  | `progressCurves.spec` (3)                              | red, restored                                                   |
| B20 | Escape does nothing                               | `WaveProgressPage.spec` (1)                            | red, restored                                                   |
| B21 | A click does not pin the pop-up                   | `WaveProgressPage.spec` (1)                            | red, restored                                                   |
| B22 | R5: the page ignores the flag                     | `WaveProgressPage.spec` (1)                            | red, restored                                                   |
| B23 | R5, R7: the buttons ignore the flag               | `WaveDetailPage.spec` (1)                              | red, restored                                                   |
| B24 | R10: the thumbnail carries its link in the markup | `signedLinks.spec` (4)                                 | red, restored                                                   |
| B25 | R10: the Deliverables player binds its link       | `signedLinks.spec` (2)                                 | red, restored                                                   |
| B26 | R10: the ad card's player binds its link          | `signedLinks.spec` (2)                                 | red, restored                                                   |
| B27 | R10: the clip tile's player binds its link        | `signedLinks.spec` (2)                                 | red, restored                                                   |
| B28 | R10: the review player binds its link             | `signedLinks.spec` (2)                                 | red, restored                                                   |
| B29 | R10: a player ignores a new link                  | `media.spec` of the package (1)                        | red, restored. `signedLinks.spec` stayed green: not its subject |

## Screens (real browser)

| #   | What was broken                                        | Spec seen red                                                                                           | Result        |
| --- | ------------------------------------------------------ | ------------------------------------------------------------------------------------------------------- | ------------- |
| B31 | The pop-up stands over its own step                    | `pl8x-progress`: the test of one agency round, by its time limit (the covered "i" could not be clicked) | red, restored |
| B32 | The invisible strip under the pop-up lies over the "i" | `pl8x-progress`: the pop-up test, by its time limit (the "i" could not be pointed at)                   | red, restored |
| B33 | The wave page's header does not wrap                   | `pl8x-progress`: "the name's room at 1600" (check added in `d76f0f47`)                                  | red, restored |
| B34 | R10: the thumbnail carries its link in the markup      | `pl8-agency`: the whole-page check                                                                      | red, restored |

B31 stopped the spec before it reached the measurement "the pop-up does not cover its own step", so that measurement itself was not
seen red.

After the breaks, at `d76f0f47`: `Picture` 53, `Route` 8, `Waves` 15 green on SQLite and PostgreSQL 16; `pl8x-progress` 6 green.

## Ruling R13 (added later on 2026-12-13, on `4c3a322b`)

| #   | What was broken                                                 | Test seen red                     | Result        |
| --- | --------------------------------------------------------------- | --------------------------------- | ------------- |
| B35 | The marks hold Strategy again                                   | `Picture` (6 of 64), `Waves` (2)  | red, restored |
| B36 | Strategy is passed although a creator is not agreed (R2)        | `Picture` (2), `Waves` (1)        | red, restored |
| B37 | No note about the unfinished parts                              | `Picture` (6), `Waves` (1)        | red, restored |
| B38 | A written script is enough, approved or not                     | `Picture` (1)                     | red, restored |
| B39 | A sent brief does not count as past the scripts                 | `Picture` (1)                     | red, restored |
| B40 | The Next bar asks for the strategy when only a creator holds it | `Picture` (1)                     | red, restored |
| B41 | The note is amber                                               | `WaveProgressPage.spec` (1 of 28) | red, restored |
