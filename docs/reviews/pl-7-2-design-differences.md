# PL-7.2 Stage 2 — differences from the design frames

Figma file `lYy90qzKk029vjoVCPExs2`. Frame 03 "Upload final ads" (node `209:7721`) and frame 05 "Monthly deliverables" (node
`209:8287`), read with `get_design_context` before each screen was built (Part 1) and read again as pictures on 2026-12-08 for this
table. The built screens were opened in a real browser (Playwright Chromium, the PL-7.2 walk stack on `pl72_walk`) at 1600 and
390 px wide; the pictures are in `/Users/pedram/pl72-walk/shots/` (outside the repository). Agent features (frame 03's "Automatic
checks" panel and "Run agent check") belong to PL-9, and "Send batch to client" belongs to PL-8; the prompt leaves them out.

## Frame 03 — Upload final ads (editor)

| #   | Frame 03                                                                                 | Built                                                                                                                                     | Why                                                                                            |
| --- | ---------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| 1   | Right rail "Automatic checks" (Catalyst Agent) and "Run agent check" button              | Right rail "What to deliver" (the wave's editing spec) and "Versions and names"; no agent panel, no agent button                          | Agent is PL-9 (left out by the prompt)                                                         |
| 2   | "Save & finish later" button                                                             | "Submit for review" button (disabled with the reason under it until every ad has a version)                                               | Nothing to save: every upload is kept on the server at once; submit is the Stage 1 rule        |
| 3   | Card header "Ad 1 · Hook A + body" with a "⋯" menu                                       | "Ad 1 · Hook A", the state pill, and the hook's words under it; no "⋯" menu                                                               | The prompt asks for the hook text; the menu had no action in this stage                        |
| 4   | Per-card line "Agent check queued"                                                       | Per-card spec line: Format and Length, each "matches" / "outside the spec" / "unknown" (information only)                                 | Agent is PL-9; the spec line is what the prompt asks for                                       |
| 5   | No version list in the frame                                                             | "VERSIONS" list per card: V2 Current, V1, who and when, play and download each, a small thumbnail each                                    | The prompt asks for versions with who and when, the current one marked                         |
| 6   | Naming rule "CREATOR_MARKET_HOOK_V#.mp4" shown to the editor                             | "Versions and names" card: the download name is made for the editor (the stored file name is kept as uploaded)                            | Stage 1 makes the download name on the server                                                  |
| 7   | Upload progress "Uploading… 64% · 58 / 91 MB"                                            | Same idea: progress bar with sent / total, a "Keep this page open while uploading" line; a dropped connection shows "Resume" and "Cancel" | Resume is the existing uploader                                                                |
| 8   | Menu: My jobs (highlighted), Open pool, Monthly deliverables, Revisions, Files, Messages | Menu: My jobs, Open pool, Deliverables, Settings; no item highlighted on the upload page                                                  | Revisions, Files and Messages are later sprints; the highlight is the PL-7.1 layout, unchanged |
| 9   | Status pill next to the title: none                                                      | "Editing" / "In review" pill next to the title; after submit a green line "Sent for review. The page is now read only."                   | The prompt asks for "In review" and the read-only page                                         |
| 10  | Thumbnail is a big gradient picture with the hook text burnt in                          | The video's first frame (the browser makes a JPEG), or a clapper placeholder when there is none                                           | Real thumbnails; the placeholder is the prompt's rule                                          |

At 390 px: the cards stack in one column, the submit button goes full width above them, the rail cards follow the ads. Page scroll
width measured 390 (nothing wider than the screen).

## Frame 05 — Deliverables (agency; the same view read-only for the editor)

| #   | Frame 05                                                                                              | Built                                                                                                                                                         | Why                                                                         |
| --- | ----------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------- |
| 1   | Title "Bolt Food — October deliverables" with the brand logo                                          | "Scripts Wave 1 — deliverables", sub line "Every ad of this wave, grouped by creator. Read only."; no brand logo                                              | Deliverables are per wave in this stage (the prompt); there is no month yet |
| 2   | "Download all" button                                                                                 | Not built; each ad has play and download                                                                                                                      | Not asked in the prompt                                                     |
| 3   | Notice "The batch goes to the client once all 18 ads are complete" with "Go to open items"            | Notice "Not ready for the client yet — 0 of 18 ads approved. Approving ads and sending them to the client come in a later update."; no button                 | The honest reason (the prompt); approval is a later stage                   |
| 4   | Rail "October batch: 16 of 18 ads complete" and states Complete / Agent flags / Editing / Not started | Rail "This wave: 7 of 18 ads uploaded · 5 creators" and states No file yet / Uploaded / In review / Changes requested / Approved, plus "Jobs in review x / y" | The Stage 1 ad states; agent flags are PL-9                                 |
| 5   | "Send batch to client" (locked) and "Client review link" card                                         | "Ready for the client: Not yet" line with a lock; no send button, no review-link card                                                                         | PL-8 (left out by the prompt)                                               |
| 6   | Group header: creator, market chip, "Edited by", "1/3 complete", fold arrow                           | Creator, market chip, "Script n · Edited by …" (or "No editor yet"), the job's state pill, "1/3 uploaded"; no fold arrow                                      | Script number and job state added so a creator with two jobs is clear       |
| 7   | Ad tile: hook, file name, state pill, "Agent: …" line                                                 | Hook, "Current: V2" (or "No file yet"), state pill, play and download buttons                                                                                 | Agent is PL-9; play and download are asked                                  |
| 8   | "3 more creators" folded row                                                                          | Every creator shown                                                                                                                                           | Kept simple for a wave's size; noted                                        |
| 9   | Group order by creator                                                                                | Order as the server returns the jobs (Hana, Emil, Filip, Dana, Nora ×2 in the walk)                                                                           | Noted for the walk; no rule was given                                       |

At 390 px the agency menu is open on arrival (the agency layout starts with its drawer open; unchanged and frozen). With it closed
the page fits: scroll width 390. With it open the PL-7.1 pictures already showed wider pages on phones (673 to 773 px); not new.

## Walk fixes (2026-12-08)

### B1 — Questions panel against a strategy step's Notes panel

There is no frame for the questions panel; the ruling is "look and behave like the strategy steps' amber Notes panel". Compared in a
real browser against the Notes panel of the USP step (`/brands/…/waves/…/strategy/usps`), at 1600 and 390, by reading computed styles.

| #   | Strategy Notes panel                               | Questions panel (editor job page and agency Manage dialog)                        | Why                                              |
| --- | -------------------------------------------------- | --------------------------------------------------------------------------------- | ------------------------------------------------ |
| 1   | Amber border 35 %, fill 7 %, radius 10, padding 18 | The same (the same `NotesPanel` component)                                        | —                                                |
| 2   | Title 15 px amber with the notes icon              | The same, title "Questions"; no count in the title                                | A count made the title wrap beside the long chip |
| 3   | Chip "Internal"                                    | "Shared with the editor" (agency) or "Shared with the agency" (editor)            | The ruling                                       |
| 4   | Expand control opens a tall side panel             | The same; the side panel is 720 wide, full window height, above the Manage dialog | The ruling                                       |
| 5   | Chip fits on one line                              | At 390 the longer chip shortens with "…" (its full text on hover)                 | The chip is longer than "Internal"               |

At 390 nothing on either page is wider than the screen (measured, agency menu closed).

### B4 — My jobs columns against frame 01 (node 209:6824)

| #   | Frame 01                                                                   | Built                                                         | Why                               |
| --- | -------------------------------------------------------------------------- | ------------------------------------------------------------- | --------------------------------- |
| 1   | Columns Job 300, Market 70, Deliverables 130, Stage 160, Due 162; rail 340 | Job, Market, Stage, Due in the same proportions; rail 340     | The frame's room (the ruling)     |
| 2   | Deliverables column                                                        | Not built                                                     | Not in PL-7.1's or PL-7.2's scope |
| 3   | —                                                                          | No sideways scroll at 1280 (measured); names stay on one line | The ruling                        |
| 4   | —                                                                          | At 390 each job stacks as a card                              | The ruling                        |

## Not compared

- The PL-7.1 job page's new Upload step and the "can no longer be given back" line have no frame of their own (frame 03 starts at
  the upload page). They were checked in the browser only.
- Colours were compared by eye from the pictures, not by reading the token values node by node.
