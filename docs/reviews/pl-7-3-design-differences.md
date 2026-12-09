# PL-7.3 Stage 2 — differences from the design frames

Figma file `lYy90qzKk029vjoVCPExs2`, page "VIDEO EDITING". Frames read on 2026-12-09: 06 "Revision round – client feedback to fix"
(node `209:8644`, with `get_design_context`), 15 "Client review – Player · Comments tab" (`209:9298`), 15b "… Script tab"
(`209:11122`) and 15c "… Details tab" (`209:11353`) (these three as pictures with `get_screenshot`, not with `get_design_context`).
There is no frame named "15a" in the file; the prompt's "15–15c" is read as 15, 15b and 15c.

Frames 15–15c are the **client's** player (PL-8). PL-7.3 builds the **agency** review player from them (plan §381: "no frame for
the agency side; built from frame 06's three columns and frame 15's player"), so the client-only parts are left out on purpose.

The built screens were opened in a real browser (Playwright Chromium, the PL-7.3 walk stack on `pl73_walk`) at 1600 and 390 px. The
pictures are in `/Users/pedram/pl73-walk/shots/`, outside the repository.

## Frame 06 — Revision round (editor)

| #   | Frame 06                                                                                        | Built (`/editor/jobs/{job}/revisions`)                                                                                                                                  | Why                                                                                |
| --- | ----------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------- |
| 1   | Round over the whole client batch ("Bolt Food October", 18 ads, "13 approved · 5 need changes") | Round per job: "Revision round 1 · Hana Horváthová — Script 1", that job's ads only                                                                                     | Ruling Q19: rounds per job; batches are PL-8                                       |
| 2   | "Download comments (.xml for Premiere)" button                                                  | Not built                                                                                                                                                               | Premiere export is not in this stage (prompt)                                      |
| 3   | "Resubmit batch · 0/5 fixed"                                                                    | "Resubmit · 0/2 fixed", disabled with the reason under it ("Upload a new version of every ad sent back first (0 of 2 done).")                                           | Per job; the reason line is the prompt's rule                                      |
| 4   | Red "Due Wed 22 Oct" pill next to the title                                                     | Due date in the line under the title ("Sent back by Ada Admin on Wed, Dec 9 · Due Wed, Jan 13"), not a pill                                                             | The due date is not overdue in the walk; no "late" colour rule was ruled           |
| 5   | Left list: file names (LUCIA_SK_HOOK-B), "3 comments", pill "Changes"                           | Left list: "Ad 2 · Hook B", "Current: V1", the state pill ("Changes requested" / "Approved" with a lock / "Uploaded")                                                   | Ads are named the way the other editing screens name them; no comment count per ad |
| 6   | Middle: player with "V1 → V2 · upload" chips under it                                           | Version chips above the player ("V1 Sent back", "V2 Current"); the player shows the sent-back version with its comment markers                                          | Same idea; the chips switch between the sent-back and the new version              |
| 7   | Right: "Client feedback · file" with ticks, strike-through when done, "Client" tag              | Right: comments with a tick (strike-through when done), time chip, initials, "Drawing" label; an editor's own reply gets an "Editor" tag                                | Agency feedback in this stage, not the client's (PL-8)                             |
| 8   | "Note from Jess" box under the comments                                                         | "Note from Ada Admin" box **above** the reply box and the comments                                                                                                      | The note is what the agency asked for; read first                                  |
| 9   | Dashed "Upload V2 · agent re-checks subtitles automatically" box in the right column            | The PL-7.2 ad card (file, spec line, "Upload V2" button, versions list) **under the player**; no agent line                                                             | One uploader everywhere (PL-7.2); agent is PL-9                                    |
| 10  | No reply box                                                                                    | A reply box (text only, no drawing) while the sent-back version is shown and no new version is up; after a new version: "Replies close once a new version is uploaded." | The prompt's editor reply rule                                                     |
| 11  | Approved ads open like the others                                                               | An approved ad shows "Approved. This ad is locked: no new version." and no uploader                                                                                     | The prompt's lock rule                                                             |
| 12  | Menu: My jobs, Open pool (4), Monthly deliverables, Revisions (2, amber), Files, Messages       | Menu: My jobs, Open pool, Revisions (count, grey badge), Deliverables, Settings                                                                                         | Files and Messages are later sprints; badge colour is the existing nav badge       |

At 390 px the page is one column: title, resubmit, ad list, player, ad card, note, reply box, comments. Page width measured 390.

## Frame 15 — Player · Comments tab (client; used for the agency player)

| #   | Frame 15                                                                              | Built (`/brands/{b}/waves/{w}/editing/jobs/{job}/review`)                                                                         | Why                                                             |
| --- | ------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------- |
| 1   | Client portal top bar (Home, Strategy & scripts, Ads, Files, Team)                    | The agency layout (side menu, top bar)                                                                                            | Agency side                                                     |
| 2   | Player fills the left side edge to edge                                               | Player in a page column with a strip of ad tabs ("Ad 1 · Hook A · In review") and version chips above it                          | The agency reviews a job of three ads; the strip picks the ad   |
| 3   | Controls: play, loop, speed, volume, timecode, draw, pin, HD, fullscreen              | Play, step back, step forward, speed, timecode, fullscreen. No loop, volume, pin or HD                                            | Not asked for; drawing is started from the comment box ("Draw") |
| 4   | Timecode `00:00:17:12` (frames)                                                       | `0:02.0 / 0:18.0` (tenths of a second)                                                                                            | Stage 1 stores `at_ms`; frame rate is not known for every file  |
| 5   | "Your decision on this ad": Approve / Request changes, a line about the batch         | "Your decision on this ad": Approve / Ask for changes; locked green line when approved; amber line when a hook change reopened it | Agency wording from the prompt; no batch                        |
| 6   | Comment cards with "Reply", "Edit", "…" menu, replies threaded (Jess, "Catalyst" tag) | Comment cards with Edit and Remove (own comments); no threads; All / Open / Done filter                                           | Threads were not ruled; filter is the prompt's                  |
| 7   | Filter and search icons over the comments                                             | All / Open / Done counts                                                                                                          | Same need, simpler                                              |
| 8   | Comment box: timecode, text, clock / pen / clip / emoji icons, send                   | Comment box: "Your comment is pinned to this moment" with the time, text, "Draw", "Comment"                                       | No attachments or emoji in this stage                           |
| 9   | Bottom bar: "5 of 18 ads reviewed", counts, "Submit feedback to Catalyst"             | Not built; "0 of 3 ads approved" at the top right                                                                                 | Client batch is PL-8                                            |
| 10  | Drawing shown as a red ellipse on the picture                                         | Drawing shown when its comment is clicked (pen, arrow, rectangle, ellipse; five colours; three widths)                            | As the prompt asks                                              |
| 11  | Markers with initials over the scrub bar                                              | Same (initials over the scrub bar, one per comment)                                                                               | —                                                               |

At 390 px the drawing tools are hidden and one line says so ("Drawing on the picture works on a computer…"); the ad strip scrolls
sideways inside itself; the page width measured 390.

## Frame 15b — Script tab

| #   | Frame 15b                                                                     | Built                                                                                                 | Why                                                                       |
| --- | ----------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------- |
| 1   | Each block with a time range (00:00 – 00:04), "Playing" on the current one    | Blocks without time ranges; the ad's hook, then the lines                                             | The script has no timings; a time range would be made up                  |
| 2   | "Comment on this line" button, comment count per line, "click a line to jump" | Not built                                                                                             | Not asked for                                                             |
| 3   | SK / EN / Both switch                                                         | SK / EN / Both switch                                                                                 | —                                                                         |
| 4   | Hook B + five lines                                                           | In the walk world only the hook is shown: the PL-7.2 seed script has 0 lines (checked in `pl73_walk`) | Walk data, not the screen: the tab lists every line the frozen script has |

## Frame 15c — Details tab

| #   | Frame 15c                                                      | Built                                                                                                           | Why                                                 |
| --- | -------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- | --------------------------------------------------- |
| 1   | "Reviewers on this ad" with each one's state                   | Not built                                                                                                       | Reviewer list is PL-8 (prompt)                      |
| 2   | Ad: file, version, format                                      | Ad: version (Current), uploaded by and when, file, format with the spec check, length with the spec check, size | Same plus the PL-7.2 spec line                      |
| 3   | Creative: creator, market, persona, hook, USPs                 | Creative: creator, market, hook with its words                                                                  | Persona and USPs are not on the editing job payload |
| 4   | Quality checks (subtitles, safe zones, end card)               | Not built                                                                                                       | Agent is PL-9                                       |
| 5   | Versions: "V1 Current version · 3 comments from you", download | Versions: "V1 Current · date · 3 comments"                                                                      | Download is on the deliverables page and ad card    |

## Found and fixed in this browser pass

1. Ad numbers read "Ad 0 · Hook A": the API's `position` counts from 0. Fixed (c4cff28b): ads are numbered by their place in the
   list, from 1, on the review, revision and deliverables screens.
2. A comment clicked while the video was loading did not move the player. Fixed (c4cff28b): the seek is kept until the file is ready.
3. Only the small time chip jumped; clicking a comment's text did nothing. Fixed (c4cff28b): the whole card jumps; tick, Edit, Remove
   keep their job.
4. The editor's tick box stretched across the comment row. Fixed (27ff1c7a).
5. Deliverables at 390 px were 428 px wide (the review line and "Review ads" did not wrap). Fixed (27ff1c7a).
6. The phone row of the Revisions list put the state across the whole width and the arrow on its own line. Fixed (27ff1c7a).

Seen and left as they are (not PL-7.3): "1 creators" on the deliverables rail (PL-7.2 string, c5a2486e); at 390 px the wave Editing
table scrolls sideways inside its card, so "Review ads" is off to the right (PL-7.2 table); full-page pictures at 390 show the top bar
drawn half way down the page, which is how a fixed bar comes out in a full-page capture, not a page fault.

## Walk fixes, 2026-12-09 (what changed against the frames)

Checked in a real browser at 1280, 1600 and 390 (`pl-7-3-review.md`, "Walk fixes"). Frames read as before; no new frame was read.

| #   | Frame                   | Before the walk                                    | Now                                                                                                          | Why                     |
| --- | ----------------------- | -------------------------------------------------- | ------------------------------------------------------------------------------------------------------------ | ----------------------- |
| 1   | 15, item 6              | No threads                                         | One level of replies under each comment, three shown, the rest behind "Show more"; as the frame threads      | Ruling C1               |
| 2   | 06, item 10             | A separate reply box for the editor                | No separate box: the editor replies under a comment; replies close once a new version is uploaded            | Ruling C1               |
| 3   | 15 (no frame part)      | Older version's comments only by switching version | A folded "Comments from V1: n, n done" under the current version; a click shows the old drawing faded        | Ruling C2; not in frame |
| 4   | 06, layout              | From 1280: 300 \| player \| 380                    | From 1600: 220 \| player \| 340; 1280 to 1599: 200 \| player, comments under the player; compact upload card | Ruling C7, measured     |
| 5   | Board (no frame)        | No editing state on the card                       | One chip on its own line: "Ads: in review / changes requested / n of m approved / approved"                  | Ruling C5; no frame     |
| 6   | Deliverables (frame 05) | "Read only"; "1 creators"; "Approving ads … later" | No "Read only" on the agency's page; plural creator count; "Sending to the client comes in a later update."  | Ruling C4               |

Seen and left: the campaign page at 390 is 393 px wide (header pill; tech-debt 163); a closed extra's note keeps the label
"(optional)" (tech-debt 164).
