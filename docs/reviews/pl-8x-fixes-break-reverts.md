# PL-8X walk fixes — break-reverts (2026-12-13)

Each gate was broken in the product code with the file tool, the named test was run in a clean shell, the file was put back with
`git checkout -- <file>`, and `git status` was empty before the next set. Screens with Vitest; B20 to B24 in Playwright Chromium on a
throwaway PostgreSQL 16 database; backend on SQLite in memory.

**Not one at a time everywhere.** B1 to B9 were broken together, B10 to B19 in a second set (B16 alone, because B14 hid it), and the
backend ones in pairs (B25+B26, B27+B28, B29+B30, B31+B32, B33+B34). Each break turned its own test red, named below.

## Screens, Vitest

| #   | What was broken                                                  | Test seen red                            | Result                                                                                                        |
| --- | ---------------------------------------------------------------- | ---------------------------------------- | ------------------------------------------------------------------------------------------------------------- |
| B1  | The status never says "sending N"                                | `clientWalkFixes`, R.X.5 and R.X.6       | red, restored                                                                                                 |
| B2  | Agency library: every wave is open                               | `clientWalkFixes`, R.X.8                 | red, restored                                                                                                 |
| B3  | Preview: an empty name stays empty                               | `clientWalkFixes`, R.X.7                 | red, restored                                                                                                 |
| B4  | The job page never says that changes are requested               | `EditorJobPage.spec`, R.X.1              | red, restored                                                                                                 |
| B5  | The editor's tick is not sent to the server                      | `EditorRevisionPage.spec`, R.X.9         | red, restored                                                                                                 |
| B6  | The agency page drops the editor's questions                     | `clientWalkFixes`, R.X.9 and R.X.10      | red, restored                                                                                                 |
| B7  | The line from an "i" ignores the other "i"s                      | `progressCurves.spec` (2)                | red, restored                                                                                                 |
| B8  | The Strategy count stands beside the grey line                   | `WaveProgressPage.spec`, R13             | red, restored                                                                                                 |
| B9  | The cursor is not put in the note box                            | none: **GREEN** in Vitest                | no unit test can see focus and scroll; the same break in the browser: `pl8-agency` test 3 (`toBeFocused`) red |
| B10 | Library: a creator always has a "Download all"                   | `clientWalkFixes`, R.X.8                 | red, restored                                                                                                 |
| B11 | "Ask the agency" is offered although the server closed it        | `EditorRevisionPage.spec`, the control   | red, restored                                                                                                 |
| B12 | "Job brief and files" leads nowhere                              | `EditorRevisionPage.spec`, R.X.1         | red, restored                                                                                                 |
| B13 | Held creators are never named                                    | `WaveProgressPage.spec` (2)              | red, restored                                                                                                 |
| B14 | The line "Sent again" never shows                                | `clientWalkFixes`, R.X.5                 | red, restored                                                                                                 |
| B15 | The preview's video does not play                                | `clientWalkFixes`, R.6.9                 | red, restored                                                                                                 |
| B16 | The steps row never says "Sent · sending 2"                      | `clientWalkFixes`, R.X.5 and R.X.6       | red, restored                                                                                                 |
| B17 | The client's Home shows every card                               | `pl8.ads.spec`, R.X.11                   | red, restored                                                                                                 |
| B18 | A batch with a new version is put under "With your agency"       | `pl8.ads.spec`, R.X.12                   | red, restored                                                                                                 |
| B19 | The client's library: every wave is open                         | `pl8.ads.spec`, "m. the Library"         | red, restored                                                                                                 |
| B35 | An amber Strategy with the grey line no longer says who holds it | `WaveProgressPage.spec`, R.X.15 with .16 | red: this WAS the code until the walk stack showed it; fixed in `ad39dd3c`                                    |

## Screens, browser

| #   | What was broken                                   | Test seen red                        | Result        |
| --- | ------------------------------------------------- | ------------------------------------ | ------------- |
| B20 | The green outline of "in progress" is gone        | `pl8x-progress` test 3               | red, restored |
| B21 | The pop-up has no column of its own               | `pl8x-progress` test 4: covers steps | red, restored |
| B22 | The line runs at the height of the steps          | `pl8x-progress` test 4               | red, restored |
| B23 | The job page's line has the browser's link colour | `pl8-agency` test 4                  | red, restored |
| B24 | No gap between the two cards                      | `pl8-agency` test 5: 0 is under 16   | red, restored |

The button "Open batch" without its style sheet was seen red by itself (no border) before it was fixed in `77aa9554`.

## Backend (`Pl8x` folder and `ClientAdPart2CanaryTest`)

| #   | What was broken                                                        | Test seen red                                                            | Result                                                                              |
| --- | ---------------------------------------------------------------------- | ------------------------------------------------------------------------ | ----------------------------------------------------------------------------------- |
| B25 | The agency may answer and tick a client comment from the internal side | `ClientCommentTickAndAskTest`, "the agency cannot answer" (201, not 404) | red, restored. "Only the job's editor ticks it" stayed green: a second gate refuses |
| B26 | The Next bar leads with the first line, not with the amber step        | `WaveProgressPictureTest` (several), `WaveProgressWavesTest` (2)         | red, restored                                                                       |
| B27 | The client ad review flag is not checked                               | `ClientCommentTickAndAskTest`, "client ad review off"                    | red, restored                                                                       |
| B28 | Only one creator is named, not two                                     | `WaveProgressPictureTest`, R.X.15                                        | red, restored                                                                       |
| B29 | The tick goes out in the portal's answer                               | `ClientCommentTickAndAskTest`, R.X.10 portal; the canary, brand side     | red, restored                                                                       |
| B30 | The reasons that tell why a creator is held are hidden                 | `WaveProgressPictureTest` (2), `WaveProgressWavesTest` (2)               | red, restored                                                                       |
| B31 | The editor's question is stored for the client to read                 | `ClientCommentTickAndAskTest` (3); the canary, brand side                | red, restored                                                                       |
| B32 | The second sending's date is not stored                                | `ClientCommentTickAndAskTest`, R.X.5                                     | red, restored                                                                       |
| B33 | The editor is given the client person's name                           | `ClientCommentTickAndAskTest`, R.X.9; the canary, editor side            | red, restored                                                                       |
| B34 | The question is hidden from the agency                                 | `ClientCommentTickAndAskTest`, R.X.10; the canary, agency side           | red, restored                                                                       |

## Addendum, the same day: the agency answers the editor (R.X.19)

One break at a time, each in a clean shell, each put back, `git status` empty after each. Here the breaks were written into the files by a
script, not with the file tool. B36 to B44 on PostgreSQL 16; B45 to B52 in Vitest; B53 in Playwright Chromium.

| #   | What was broken                                                        | Test seen red                                             | Result        |
| --- | ---------------------------------------------------------------------- | --------------------------------------------------------- | ------------- |
| B36 | The agency's answer is stored for the client to read                   | `ClientAdPart2CanaryTest`, the comment canary, brand side | red, restored |
| B37 | The editor's bell carries a client person's name                       | the names canary. First try **GREEN**, see below          | red, restored |
| B38 | The replies the editor reads carry a client person's name              | the names canary                                          | red, restored |
| B39 | The editor's bell names the batch                                      | the canary, "no batch id to the editor"                   | red, restored |
| B40 | The agency may answer where nothing was asked                          | `ClientCommentTickAndAskTest` (201, not 422)              | red, restored |
| B41 | The agency may answer a comment the editor was never sent              | `ClientCommentTickAndAskTest` (422, not 404)              | red, restored |
| B42 | An unread bell about another reply swallows the question's bell        | `ClientCommentTickAndAskTest`                             | red, restored |
| B43 | The client ad review flag is not checked                               | `ClientCommentTickAndAskTest` (2)                         | red, restored |
| B44 | "Answer the editor" stays offered after a new version                  | `ClientCommentTickAndAskTest`                             | red, restored |
| B45 | The answer is sent by the route that goes to the client                | `clientWalkFixes`, R.X.19                                 | red, restored |
| B46 | The line "who reads this" comes only after typing                      | `clientWalkFixes`, R.X.19 (2)                             | red, restored |
| B47 | "Answer the editor" looks like "Reply to the brand"                    | `clientWalkFixes`, R.X.19                                 | red, restored |
| B48 | The page does not go to the question                                   | `clientWalkFixes`, R.X.19                                 | red, restored |
| B49 | The bell does not say which question                                   | `commentReplyDestination.spec`                            | red, restored |
| B50 | The editor's bell opens the round on the wrong ad                      | `EditorRevisionPage.spec`, R.X.19                         | red, restored |
| B51 | The question stays folded among older replies                          | `clientWalkFixes`, R.X.19                                 | red, restored |
| B52 | A bell of another batch, pressed on an open ad page, reads nothing new | `clientWalkFixes`, R.X.19                                 | red, restored |
| B53 | Pressing the bell leads to the job's review page, as before            | `pl8-agency` test 4, in the browser                       | red, restored |

B37: the break took "a client person" without an order and got Ben, whom the canary does not look for; it looks for Zelda and the word of
her surname. With Zelda it was red. So **the names canary proves the wall for the person it names, not for every person in the test.**

The waves route pin (`WaveApiTest`, B1) was seen red without its fix (14, not 13) and green with it.
