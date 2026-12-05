# PL-6.3 stage 2: design differences

Frames read on 2026-12-04 with `get_design_context` (file `lYy90qzKk029vjoVCPExs2`, page STRATEGY & SCRIPT WRITING): 12d `133:4`,
12e `136:2`, 12f `137:2`, 12g `137:129`, 12h `138:2`, 12i `138:144`, 12j `138:196`, 13 `Main` `140:67`. 12a (lock-screen pushes) and 12b
(Payments tab) are ruled out and were not compared. Built screens were opened at 390 (the frames are phone-wide) and at 1600, and every
screenshot was read.

## VISUAL differences fixed in this stage

| Frame | What the frame draws                                           | What was built                                                    |
| ----- | -------------------------------------------------------------- | ----------------------------------------------------------------- |
| 12h 1 | Empty slot: dashed accent border                               | Dashed primary border on an empty slot                            |
| 12h 4 | Failed upload: red card, red title                             | Error-coloured border and state text (was orange)                 |
| 12h 6 | Re-film requested: red card, red title                         | Error-coloured border and state text (was orange)                 |
| 12h 3 | "Uploaded" in green                                            | Success-coloured state text                                       |
| 12j   | Red banner "clips need a re-film"                              | Error banner (was warning)                                        |
| 13    | Clip buttons and chips in theme colours                        | No hex colour left in the review dialog (commit `dcce4b54`)       |
| 6.2   | Calendar day label of another agency's work (cut: "Working o") | Label is short ("Working on another campaign") and wraps, not cut |

## VISUAL differences left (not fixed; the screen works, the look is plainer than the frame)

- Creator: no script overview page ("9 / 19 clips" card, hook and line list rows with counts and an "Amended" chip) and no separate
  hook or line page with "Next: Hook B". The footage is one scrolling section of slot cards under the brief.
- Creator: an uploaded slot shows file name and size, not a thumbnail with a duration badge (12e, 12f, 12h 3, 12h 7).
- Creator: the "Upload clip" control is a button and a "Record" button, not one large dashed tile; the source choice is the phone's own
  sheet, not the frame's 12g sheet.
- Creator: 12i "Sent for review" is an information bar on the brief page, not a full screen with a summary table.
- Creator: 12j shows the red banner and the marked slots on the brief page; there is no progress bar split into approved and re-film.
- Agency: the review is a dialog from the card with filter chips (All, Amended, Needs re-film, Unreviewed) and one player per slot; frame 13
  is a whole page with a right rail ("Footage review" counts, "Creator amendments", "Note from creator") and a thumbnail grid per line.
- Agency: the player shows no poster picture before play.
- Mobile 390, agency: the board drawer's title row sits under the dimmed header (page-level, unchanged from 6.2).

## FUNCTIONAL differences (listed, not built; every one is ruled out or has no ruling)

| Frame      | Drawn                                                                                                                                                                                                | Built                                                                                                 |
| ---------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------- |
| 12g        | "Browse files · iCloud, Google Drive, Files"                                                                                                                                                         | Not built (ruling: camera roll or record)                                                             |
| 12h 5, 13  | Orientation, length and format checks, "Keep anyway", "Format warnings"                                                                                                                              | Not built (ruling: no automatic video checks)                                                         |
| 12i        | "Catalyst will review your clips within 48 hours"                                                                                                                                                    | Not built (a promise nobody ruled)                                                                    |
| 12j        | "2 re-films left", "Due Mon 27 Oct"                                                                                                                                                                  | Not built (no limit and no re-film date ruled)                                                        |
| 12h 6      | "Previous take stays visible in history"                                                                                                                                                             | Not built (take history); the old file is kept only until the new one finishes                        |
| 12e, 13    | "Amendment accepted", "Accept amendment", "Ask to use original", EN back-translation                                                                                                                 | Not built (a plain optional "What I actually said" note; no back-translation)                         |
| 13         | "Approve all & send to client", "Preview as client", "Share with client"                                                                                                                             | Not built (the client never sees raw footage; send or preview as client is out)                       |
| 12b        | Payments tab                                                                                                                                                                                         | Not built (ruled out)                                                                                 |
| 12h 2      | "Continues in the background"                                                                                                                                                                        | Not built. The app cannot upload in the background; the page says "Keep the app open while uploading" |
| 12e        | "I amended this line slightly" switch                                                                                                                                                                | A note box is always there for a hook or line; there is no switch                                     |
| 12d, 13    | Per-section "Approve" of an amendment                                                                                                                                                                | Approve and "Ask to re-film" apply to a clip                                                          |
| (no frame) | Re-film note dialog, "can't play this clip, download it", resume prompt "Pick the same video", Submit with B-roll warning, "Footage uploaded" chip on the card, "Footage approved" mark on the board | Built from the rulings; there is nothing to compare with                                              |

## Update 2026-12-05 (the walk fixes)

**A1 moves the page closer to frame 12.** The footage is no longer one long list under the brief: each approved script is its own group with a header ("Script 2"), a summary ("3 hooks, 2 script lines, 2 B-roll shots · 5 of 7 uploaded") and the "Updated" mark, and each hook, line and B-roll card carries its own slot, as frames 12d and 12e draw the slot under the line it belongs to. The separate "Your footage" list that repeated each hook's text is gone.

**Still differs from the frames:**

- Still no script overview page ("9 / 19 clips" card) and no separate hook or line page with "Next: Hook B": the groups are collapsible sections on the one brief page.
- Still no thumbnail or duration on an uploaded slot (file name and size only).
- Still two buttons ("Upload clip", "Record") instead of one dashed tile and the 12g sheet.
- Still 12i as an information bar, 12j as a banner plus marked slots, no progress bar split into approved and re-film.
- The agency review is still a dialog with filter chips (frame 13 is a page with a right rail and a thumbnail grid); the player still has no poster picture. The dialog now has one fixed size, framed sections (the green approved frame stays) and one banner at the top.
- New, no frame: an approved clip can go back to "Ask to re-film" until editing starts (ruling A8); "I have read it" sits above the script groups and opens the slots (ruling A2); the Submit warning for empty B-roll is a bottom sheet.
- All functional differences above are unchanged.
