# PL-5.1 — design differences (Ruling 10)

Figma file `lYy90qzKk029vjoVCPExs2`, read in this session with `create_session` + `get_design_context` (skill `figma-design-to-code` loaded first from the MCP resource), all five frames, each screenshot looked at (13:4412 and 13:3108 came back without an image from `get_design_context`; I fetched them with `get_screenshot` and read them: `/tmp/pl51/shots/figma-13-4412.png`, `figma-13-3108.png`).

Built screens were opened in a real browser on the walk stack (`pl51_walk`) at 1600 px (the frames are 1600 wide) and, for the portal, at 390 px. Built shots: `/tmp/pl51/shots/p-concepts-1600.png`, `p-creators-1600.png`, `p-scripts-1600.png`, `p-comments-open-1600.png`, `p-viewer-1600.png`, `a-concepts-1600.png`, `a-creators-1600.png`, `a-scripts-1600.png`.

Kind: **VISUAL** = looks different, same behaviour (fixed or listed as kept with the reason); **FUNCTIONAL** = behaves or carries different content (listed for Pedram, not changed here).

## 13:5062 — portal Concepts, "Your approval" panel

| Element                 | Frame                                                                                 | Built                                                                                                                      | Kind                                                                                                            |
| ----------------------- | ------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- |
| Panel title             | "Your approval"                                                                       | "Your approval"                                                                                                            | same                                                                                                            |
| Progress bar            | one segment per concept, green / grey / red                                           | same                                                                                                                       | same                                                                                                            |
| Count line              | "1 of 3 concepts approved"                                                            | "2 of 4 approved"                                                                                                          | VISUAL (copy), kept: the step tab already says "n of m approved"; Pedram to say if he wants the longer line     |
| Row                     | number + title, status pill at the right                                              | number + title on one line with ellipsis, comment icon with open count, status pill at the right                           | same, plus the ruled comment icon (C2)                                                                          |
| Status words            | "Approved", "Awaiting you", "Being revised"                                           | "Approved", "Awaiting", "Changes requested"                                                                                | VISUAL (copy), kept: the words are the ones on the card itself, so the panel and the card agree                 |
| Lock note               | "Creator selection and scripts start once every concept is approved." in an amber box | not drawn                                                                                                                  | FUNCTIONAL (content): the portal does not know the wave's rule text; list for Pedram                            |
| Comments panel under it | a separate "Comments" panel with a feed and a "Comment on a concept…" field           | not drawn; comments are on the concept, grouped by part (ruling B)                                                         | FUNCTIONAL (ruled in Part B)                                                                                    |
| Narrow width            | not in the frame                                                                      | compact summary above the cards                                                                                            | ruled (C2)                                                                                                      |
| Cards                   | two columns, 1 and 3 left, 2 right                                                    | two independent columns, no hole under a short card, one column when narrow; order 1 2 3 left to right where heights allow | VISUAL, chosen by me: each card goes to the shorter column, so the order is left-right-left when both are level |
| Card header             | "CONCEPT n", stage, title, tags                                                       | same                                                                                                                       | same                                                                                                            |
| Answer bar              | text "Undo" link at the right of the approved row                                     | a secondary "Undo" button (ruled C5)                                                                                       | VISUAL, ruled                                                                                                   |
| Picture captions        | file name under each picture                                                          | "Reference picture n"                                                                                                      | FUNCTIONAL: the server never sends a file name (pinned by a test)                                               |

## 13:4096 — portal Creators and Scripts

| Element            | Frame                                                                                                                    | Built                                                                                                                            | Kind                                                      |
| ------------------ | ------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------- |
| Pages              | one page "Creators & scripts"                                                                                            | two tabs, Creators (cards only) and Scripts (scripts grouped under their creator, side list plus the script)                     | FUNCTIONAL (ruled C1): list for Pedram                    |
| Creator answer     | pill + two stacked buttons in the card's right column                                                                    | one row under the card: state, date, Undo, Suggest another (ruled C5)                                                            | VISUAL, ruled                                             |
| Example content    | three picture thumbnails and "View profile"                                                                              | the host names as links (instagram.com …)                                                                                        | FUNCTIONAL: the shared data holds links, not thumbnails   |
| Creator photo      | portrait                                                                                                                 | placeholder (the walk data had no photo yet; the new seed has real-sized pictures)                                               | data                                                      |
| Script header      | title, persona line, "Request changes" + "Approve script" at the right                                                   | same                                                                                                                             | same                                                      |
| Hook / line blocks | language columns, reference pictures with a viewer hint                                                                  | same                                                                                                                             | same                                                      |
| Comments           | a right-hand panel with "Open 1 / Resolved 4", the thread of "Line 3" highlighted, a composer, "Other scripts to review" | comments sit on the thing itself, grouped by part with a badge on each hook, line and picture; "Other scripts" are the side list | FUNCTIONAL (ruled Part B)                                 |
| Line comment chip  | amber chip "Anna K.: … Jess replied" above the line                                                                      | a count badge on the line's heading; a click opens that group                                                                    | FUNCTIONAL (ruled B2: no comment text outside the thread) |
| Picture viewer     | not in the frame                                                                                                         | large picture, comments beside it (wide) or under it (narrow)                                                                    | ruled C4                                                  |

## 13:4412 — agency Concepts

| Element                      | Frame                                                                   | Built                                                                                                        | Kind                      |
| ---------------------------- | ----------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------ | ------------------------- |
| Header, stepper, market tabs | as drawn                                                                | same                                                                                                         | same                      |
| Status pill on the card      | one pill ("Approved by client", "Awaiting client", "Changes requested") | one pill (C6; the second "changed since approval" pill is gone from the header and shown in the answer area) | same                      |
| "CONCEPT n" label            | one line                                                                | one line                                                                                                     | same                      |
| "Send to client"             | normal button at the right of the banner                                | a normal-size primary button on the card                                                                     | VISUAL, ruled (C6)        |
| Notes                        | an amber "Notes" panel at the right, "Internal"                         | amber panel stays separate, "Internal"                                                                       | same                      |
| Comments                     | a "Comments (3)" panel at the right with a feed                         | comments inside each concept card, under a blue "Visible to the client" frame, grouped by part               | FUNCTIONAL (ruled Part B) |
| Per-card comment count       | small count in the card header                                          | badge with the open count in the header and on the picture                                                   | same                      |

## 13:1953 — agency Creators

| Element                     | Frame                   | Built                                                                                              | Kind                                                          |
| --------------------------- | ----------------------- | -------------------------------------------------------------------------------------------------- | ------------------------------------------------------------- |
| Card grid                   | four across, add tile   | same                                                                                               | same                                                          |
| Photo                       | portrait                | letter tile when the creator has no photo (data)                                                   | data                                                          |
| Persona and status controls | two selects on the card | persona select; status shown as text with "Follows the campaign. Change it on the campaign board." | FUNCTIONAL: ruled earlier (status follows the campaign board) |
| Client answer on the card   | not in the frame        | the client's answer, "Record on the client's behalf", History                                      | ruled (PL-5.1)                                                |
| Comment badge               | not in the frame        | count next to the name; the box sits in a blue frame at the foot of the card                       | ruled B2 / B4                                                 |

## 13:3108 — agency Scripts

| Element             | Frame                                   | Built                                                                                                                           | Kind                                                   |
| ------------------- | --------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------ |
| Left list           | creators with scripts, status chips     | same                                                                                                                            | same                                                   |
| Header              | title, flags, view switch               | same                                                                                                                            | same                                                   |
| Status row / banner | step chips; no banner                   | step chips, plus a green banner naming the person who approved (A6)                                                             | ruled                                                  |
| Hooks, lines        | as drawn                                | same, with a comment badge on each hook, line and picture tile                                                                  | ruled B2                                               |
| Right panel         | "Notes" (amber) and "Comments (2)" feed | amber notes panels at the right; client comments in a blue "Visible to the client" frame under the status area, grouped by part | FUNCTIONAL (ruled Part B)                              |
| Second notes panel  | one                                     | two panels ("Notes on this script" and "Notes")                                                                                 | VISUAL, pre-existing, not touched (outside this round) |

## Fixed in this round (VISUAL)

Button colours in the answer bars (A5), the approved-row of the creator (C5), Undo as a secondary button (C5), the concept status pill (C6), the "CONCEPT n" label (C6), "Send to client" size (C6), the invisible agency comment field and its contrast (B4), the picture viewer layout at both widths (C4), the panel rows (C2), the card columns (C3).

## FUNCTIONAL, for Pedram

1. Creators and Scripts are two tabs (frame: one page).
2. Comments are grouped per part, on the thing itself, with badges (frame: a right-hand feed).
3. The portal has no lock note under "Your approval" (the frame has one).
4. Example content shows links, not thumbnails (the data has no thumbnails).
5. Picture captions read "Reference picture n" (no file name is ever sent).
6. The agency creator card shows the status as text, not as a select.
7. Panel wording ("n of m approved", "Awaiting", "Changes requested") differs from the frame's longer wording.
