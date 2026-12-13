# PL-8 walk fixes — break-reverts (2026-12-12 and 2026-12-13)

Each gate was broken in the product code with the edit tool, the named test was run and seen red, the code was put back with the edit
tool, and `git status` was read empty after each group. Source: the session's log (`br-log.txt` in the session scratchpad, not in the
repository). Backend runs on SQLite in memory unless said; screens with Vitest; two layout gates in Playwright Chromium.

`WalkFixes` = `ClientAdWalkFixesTest`, `clientWalkFixes` = `apps/main/src/modules/editing/clientWalkFixes.spec.ts`,
`pl8.ads` = `apps/portal/tests/unit/pl8.ads.spec.ts`.

## Backend

| #    | Gate (what was broken)                                            | Test seen red                                         | Result                        |
| ---- | ----------------------------------------------------------------- | ----------------------------------------------------- | ----------------------------- |
| B1   | F2: internal comments open with the flag off                      | `WalkFixes` (1 of 13)                                 | red, restored                 |
| B2   | F2: an ad the brand APPROVED opens for internal comments too      | `WalkFixes` (1)                                       | red, restored                 |
| B3   | F2: the editor reads held comments before "Send to editor"        | `WalkFixes` (2)                                       | red, restored                 |
| B4   | F2: "Send to editor" does not release the held comments           | `WalkFixes` (2)                                       | red, restored                 |
| B5   | F2: the client's scope lets a held internal comment through       | `WalkFixes` (1)                                       | red, restored                 |
| B5b  | The same break                                                    | the comment canary `ClientAdPart2CanaryTest` (3 of 4) | red, restored                 |
| B6   | F2: the editor may write on the locked ad too                     | `WalkFixes` (1)                                       | red, restored                 |
| B7   | F2: a reply on a held comment rings the editor's bell             | `WalkFixes` (1)                                       | red, restored                 |
| B8   | F4: the editor is told of the client batch                        | `WalkFixes` (1)                                       | red, restored                 |
| B9   | F17: every change request marked as the client's                  | `WalkFixes` (1)                                       | red, restored                 |
| B10  | F5: a batch is never "Ready to send again"                        | `WalkFixes` (1)                                       | red, restored                 |
| B11  | F5: a withdrawn batch does not say so                             | `WalkFixes` (1)                                       | red, restored                 |
| B12  | F10: the batches to review are not first                          | `WalkFixes` (1)                                       | red, restored                 |
| B13  | F15: downloads offered while the switch is off                    | `WalkFixes` (1)                                       | red, restored                 |
| B14  | F15: downloads offered before the Submit of a batch sent again    | none: **GREEN**. A real gap: nothing tested it        | test extended (`c1bbc02d`)    |
| B14b | The same break                                                    | `WalkFixes` (1)                                       | red, restored                 |
| B15  | F9: the preview shows the brand's unsent drafts                   | `WalkFixes` (1)                                       | red, restored                 |
| B16  | F7: the ads of a batch in the order they were added (B, C, A)     | `WalkFixes` (1)                                       | red, restored                 |
| B17  | F7, F16: the libraries newest first (C, B, A)                     | `WalkFixes` (1)                                       | red, restored                 |
| B18  | F9: staff may ask for the preview before sending                  | `WalkFixes` (1)                                       | red, restored                 |
| B19  | F9: a withdrawn batch can be previewed                            | `WalkFixes` (1)                                       | red, restored                 |
| B20  | F2: the database lets a client's comment be held (CHECK loosened) | `ClientAdSchemaChecksTest` on PostgreSQL 16 (1 of 5)  | red, restored, 5 passed after |

## Agency and editor screens

| #    | Gate (what was broken)                                                     | Test seen red                      | Result        |
| ---- | -------------------------------------------------------------------------- | ---------------------------------- | ------------- |
| M1   | F2: the internal comment box stands on a closed ad                         | `clientWalkFixes` R.6.2            | red, restored |
| M2   | Flag off: the ad page still asks the server                                | `clientWalkFixes` R.6.2 "flag off" | red, restored |
| M3   | F2: internal comments listed in the "Client" card                          | `clientWalkFixes` R.6.2            | red, restored |
| M4   | F5 b: "Ready to send again" still on the Editor step                       | `clientWalkFixes` R.6.5            | red, restored |
| M5   | F9: the preview offered before a creator is ticked                         | `clientWalkFixes` R.6.9            | red, restored |
| M6   | F5 d: "Send to client" opens although every job is in a batch              | `clientWalkFixes` R.6.5            | red, restored |
| M7   | F5 c: staff see "Send again" on the card                                   | `clientWalkFixes` R.6.5            | red, restored |
| M8   | F16: staff see "Download all" of a wave                                    | `clientWalkFixes` R.6.16           | red, restored |
| M9   | F16: a creator's "Download all" takes the whole wave                       | `clientWalkFixes` R.6.16           | red, restored |
| M10  | F17: the round names the agency person only                                | `EditorRevisionPage.spec` R.6.17   | red, restored |
| M11  | F3: no marker for the client's comments                                    | `EditorRevisionPage.spec` R.6.3    | red, restored |
| M12  | F6: play stays in the small tile                                           | `EditorRevisionPage.spec` R.6.6    | red, restored |
| M13  | F1: the hint a loose line again, and the quiet line gone (two at once)     | `EditorJobPage.spec` (2)           | red, restored |
| M14  | F4: no batch link on the review page                                       | `clientWalkFixes` R.6.4            | red, restored |
| M14b | The same break, after the test's pretend server was completed (`4c38705b`) | `clientWalkFixes` R.6.4 (1 of 12)  | red, restored |
| M15  | F3: the client's marker without its "Client" label (`ReviewPlayer.vue`)    | `EditorRevisionPage.spec` R.6.3    | red, restored |

## Client portal

| #        | Gate (what was broken)                                      | Test seen red                                          | Result                                  |
| -------- | ----------------------------------------------------------- | ------------------------------------------------------ | --------------------------------------- |
| P1       | F10: a batch sent again reads "To review"                   | `pl8.ads` R.6.10                                       | red, restored                           |
| P2       | F13: the page of folders stays in between                   | `pl8.ads` R.6.13                                       | red, restored                           |
| P3       | F14: the colleague's note not shown                         | `pl8.ads` R.6.14                                       | red, restored                           |
| P4 to P8 | first attempt                                               | none: **no test ran**                                  | not valid: the P4 edit broke the syntax |
| P4b      | F15: the download button drawn with nothing to download     | `pl8.ads` R.6.15                                       | red, restored                           |
| P5b      | F16: "Download all" takes ads whose downloads are off       | `pl8.ads` m. the Library                               | red, restored                           |
| P6b      | F16: no "Downloads are off" sentence                        | `pl8.ads` m. the Library                               | red, restored                           |
| P7b      | F11: no row of ads on the review page                       | `pl8.ads` R.6.11                                       | red, restored                           |
| P8b      | F11: an unsent drawing follows the client to the next ad    | none: **GREEN**. A real gap: nothing tested it         | test extended (`18effc70`)              |
| P8c      | The same break                                              | `pl8.ads` R.6.11                                       | red, restored                           |
| W1       | F12: the date on a folder card cut off                      | `playwright/pl8/pl8.spec.ts` "frame 14"                | red, restored, 14 passed after          |
| W2       | F11: the player 62vh high, its buttons under the Submit bar | `playwright/pl8/pl8.spec.ts` "frame 15" (893 px > 831) | red, restored, 14 passed after          |

## Not break-reverted

- F8 is walk tooling. Its first version did not run at all (two creators with one e-mail); found by the reseed, fixed in `83c5b442`.
- F15's progress line and F16's progress line on the two library pages: tested, not broken on purpose.
- F16's smaller tiles and the order of headings on the agency's page: read in pictures; the server's order is B17.
- The count line and the two filters of both libraries: tested, not broken on purpose.
- Strings: the existing parity test covers keys and placeholders; not broken again here.
