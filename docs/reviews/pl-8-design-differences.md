# PL-8 Session B — differences from the design frames

Figma file `lYy90qzKk029vjoVCPExs2`, page "VIDEO EDITING". Frames read on 2026-12-10 as pictures (`get_screenshot`, 1600 px):
07 `209:9858`, 12 `209:8914`, 14 `209:9119`, 15 `209:9298`, 15b `209:11122`, 15c `209:11353`, 16 `209:9536`, 17 `209:11035`.
`get_design_context` was **not** used this time (it was read in the session's first part; this file compares pictures). Frames 08 to
11 and 13 (invite mail, first visit, code, returning visitor, reviewer menu) are not built: the portal has its own sign-in and people
(plan RQ1 to RQ4). The 390 px layouts have no frame; they are built from the design system.

The built screens were opened in Playwright Chromium on the PL-8 browser stack (`playwright.pl8.config.ts`, both apps, seeded by
`walk:seed-pl8`), at 1600 and 390 px. Every picture named here was read. Full-page pictures at 390 px draw the sticky Submit bar over
the content at its viewport place; that is how the picture is taken, not the page (the page scrolls under the bar).

## 390 px, per portal screen

| Screen                               | Checked at 390 px                                                                         |
| ------------------------------------ | ----------------------------------------------------------------------------------------- |
| Ads tab and Library (`p10-library`)  | Yes: batch card and the two Library cards in two columns, no sideways scroll              |
| Batch overview (`frame12-overview`)  | Yes: one folder card full width, message box, hint, sticky footer                         |
| Creator folder (`frame14-folder`)    | Yes: one ad card per row, decision select full width                                      |
| Player, Comments (`frame15-player`)  | Yes: player full width; "Drawing on the picture needs a computer"; decision; comment list |
| Player, Script (`frame15b-script`)   | Yes: audio and on-screen hook words in EN, SK, HU                                         |
| Player, Details (`frame15c-details`) | Yes (shot added 2026-12-10): label and value columns fit                                  |
| Submit dialog (`frame16-submit`)     | Yes: the dialog fits; counts and both buttons visible                                     |
| Confirmation (`frame17-sent`)        | Yes: one column, both buttons stacked                                                     |
| Home item (`home`)                   | Yes: "Review 3 ads in Review Wave 2 · first look" with Review                             |

The spec enforces at each of these that nothing reaches past the right edge (`atWidth`), and that no editor's name, file name or
signed link is in the page (`clean`). The agency screens are desktop only (R.5.20); their 390 px pictures are kept as evidence only.

## Frame 07 — Send batch to client (agency)

| #   | Frame 07                                                                  | Built (`agency-a-send-dialog`)                                                           | Why                                                     |
| --- | ------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------- | ------------------------------------------------------- |
| 1   | Title "Send October batch to Bolt Food", "18 ads · all complete · checks" | "Send to client" with a line saying what the brand sees                                  | Plan: one batch per send, named by the agency           |
| 2   | Reviewers by name and e-mail, "Can approve"                               | Not built; a "Creators" list with a tick per creator and its ad count                    | RQ1: the brand's portal people review; no list per send |
| 3   | —                                                                         | "Batch name" field                                                                       | Plan: the agency names each batch                       |
| 4   | Message (optional)                                                        | Message (optional), "Shown at the top of the batch in the portal. Never sent by e-mail." | Same; the e-mail rule is RQ11                           |
| 5   | Link settings: remember 90 days, anyone at @bolt.eu, link expires         | Not built                                                                                | No review link: the portal's sign-in (RQ2)              |
| 6   | Allow downloads                                                           | "Allow downloads of approved ads" with its line                                          | Same                                                    |
| 7   | Review address with "Copy link"                                           | Not built                                                                                | No link (RQ2)                                           |
| 8   | "Send to 2 reviewers"                                                     | "3 ads will be sent", Cancel, Send                                                       | No reviewer list                                        |

## Frame 12 — Batch overview (portal)

| #   | Frame 12                                                                                  | Built (`frame12-overview`)                                                                                      | Why                                                          |
| --- | ----------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------ |
| 1   | Title "Bolt Food — October deliverables", line with wave, count, "prepared by…", due date | Batch name as title; line "wave · 3 ads from 1 creator · sent by <agency>"; back link "All ads and the library" | No due date is stored; the agency's name, not "Catalyst"     |
| 2   | —                                                                                         | The agency's message in a box under the title                                                                   | Plan: the message shows in the portal, not by e-mail         |
| 3   | Select box, "6 folders · 18 ads · 1.4 GB", Group by, Download all                         | Not built                                                                                                       | Download only per approved ad (RQ13); one grouping           |
| 4   | Folder card: three thumbnails                                                             | One folder picture                                                                                              | Thumbnails are signed; one picture per card keeps calls down |
| 5   | Name, market chip, "3 ads", download icon, status pill                                    | Name, market chip, "3 ads", status pill; no download icon                                                       | RQ13                                                         |
| 6   | Hint "Open any ad to leave comments…"                                                     | Same words, edited                                                                                              | —                                                            |
| 7   | Footer: progress, three counts, "Submit feedback to Catalyst"                             | Same; Submit names the agency; the footer sits inside the page width                                            | The agency, not Catalyst                                     |
| 8   | Bell and name menu in the bar                                                             | The portal's existing bar (language, name, Sign out)                                                            | Unchanged portal shell                                       |

## Frame 14 — Creator folder (portal)

| #   | Frame 14                                                            | Built (`frame14-folder`)                                                                 | Why                                        |
| --- | ------------------------------------------------------------------- | ---------------------------------------------------------------------------------------- | ------------------------------------------ |
| 1   | Title, "Slovakia · 3 ads · Script 1 — 'The Office Lunch Organiser'" | Title, "Slovakia · 3 ads", back link to the batch                                        | The script title is not in the client view |
| 2   | "3 ads · 243 MB", "Download folder"                                 | Not built                                                                                | RQ13                                       |
| 3   | Select box per card                                                 | Not built                                                                                | No bulk action                             |
| 4   | File name "LUCIA_SK_HOOK-A_V1.mp4"                                  | "Hook A"                                                                                 | R.5.15: never a file name                  |
| 5   | "Catalyst · 20 Oct", comment count, download                        | "<agency> · Dec 10" (one line, ellipsis), comment count; download only when downloadable | The agency's name; RQ13                    |
| 6   | Status menu with coloured pills                                     | "Your decision" select: Not reviewed / Approved / Changes requested                      | Vuetify select; the same three values      |

## Frame 15 — Player, Comments tab (portal)

| #   | Frame 15                                                                | Built (`frame15-player`)                                                                                        | Why                                                 |
| --- | ----------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- | --------------------------------------------------- |
| 1   | Player fills the left, no title                                         | Back link (creator) and the ad's label above the player                                                         | Where am I, in a page that is not a full-screen app |
| 2   | Controls: play, loop, 1.0x, volume, timecode, pen, pin, HD, full screen | Play, frame back and forward, 1.0x, timecode, full screen (the PL-7 player)                                     | Shared player of PL-7 (packages/client-view)        |
| 3   | Avatar markers on the scrubber                                          | Same (initials)                                                                                                 | —                                                   |
| 4   | Decision panel, "Changes requested · 3 comments will go…"               | Decision panel with its own line ("Approve this ad, or ask for changes…")                                       | R.5.15 (4): the portal's own panel                  |
| 5   | Comments with "You", replies "Jess · Catalyst", Reply / Edit            | One list: brand people by name, agency people "first name · agency"; drafts "Not sent yet"; Reply, Edit, Delete | R.5.15 (5)                                          |
| 6   | Filter and search icons                                                 | Not built                                                                                                       | Few comments per ad                                 |
| 7   | Composer with clock, pen, paperclip, smile, send                        | Time chip, "Your comment", Draw, Comment                                                                        | No attachments or emoji; drawing at 1600 only       |

## Frame 15b — Script tab

| #   | Frame 15b                                                                         | Built (`frame15b-script`)                                                            | Why                                          |
| --- | --------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------ | -------------------------------------------- |
| 1   | "Script 1 · Hook B + body", "Approved by you on 3 Oct"                            | Not shown                                                                            | The sent script's frozen words only (R.5.13) |
| 2   | SK / EN / Both                                                                    | One button per script language, plus "Both" (here EN, SK, HU, Both)                  | The wave's languages; "Both" means all shown |
| 3   | Line cards with time ranges and comment counts, "Playing", "Comment on this line" | Hook card: "Audio hook" and "On-screen text", each in every language; then the lines | No time ranges are stored; no line comments  |

## Frame 15c — Details tab

| #   | Frame 15c                                                             | Built (`frame15c-details`)                           | Why                                       |
| --- | --------------------------------------------------------------------- | ---------------------------------------------------- | ----------------------------------------- |
| 1   | Reviewers on this ad with their status                                | Not built                                            | One decision per ad for the brand (RQ3)   |
| 2   | File, "uploaded by Catalyst", format and size                         | Ad label, version, length, "Sent <date> by <agency>" | R.5.15 (2): no file name, no editor       |
| 3   | Creative: creator and slot, market and subtitles, persona, hook, USPs | Creator, market, hook with its words                 | R.5.15 (2): client-safe fields only       |
| 4   | Quality checks                                                        | Not built                                            | No checks are run on ads                  |
| 5   | Versions with download                                                | Not built                                            | One version per item; download in Library |

## Frame 16 — Submit

| #   | Frame 16                              | Built (`frame16-submit`)                                                          | Why                                            |
| --- | ------------------------------------- | --------------------------------------------------------------------------------- | ---------------------------------------------- |
| 1   | The overview at 100 %, Submit enabled | Same footer at 100 %; Submit opens a dialog "Send your feedback?" with the counts | It cannot be undone, so it is confirmed (plan) |

## Frame 17 — Feedback sent

| #   | Frame 17                                                 | Built (`frame17-sent`)                      | Why                                             |
| --- | -------------------------------------------------------- | ------------------------------------------- | ----------------------------------------------- |
| 1   | "We've emailed a copy of your feedback to anna@bolt.eu." | "<agency> has your decisions and comments." | No copy by e-mail (RQ11); no address on screen  |
| 2   | Pills: approved, changes, comments                       | Same                                        | —                                               |
| 3   | What happens next, four steps with names and dates       | Four steps, no person's name, no dates      | No due dates stored; names stay with the agency |
| 4   | "View my comments", "Download 13 approved ads"           | Same (download only when allowed)           | RQ13                                            |

## The agency screens without a frame

The batch page, the brand's feedback, Send again and the Ad library (`agency-b` to `agency-f`) have no frame. They use the PL-7
cards, pills and rail. Seen at 1600 px; the 390 px pictures show the shell's fixed menu (tech-debt 123, R.5.20).

## After the walk fixes (R.6.1 to R.6.17, 2026-12-12 and 2026-12-13)

Figma was **not** read again: the frame column below is taken from the tables above. Where a row here and a row above differ, this one
is what is built now. Every picture named was read, at 1600 px and, for the portal, at 390 px. All differences are Pedram's rulings.

| Screen (picture)                            | Frame                               | Built now                                                                                               | Ruling         |
| ------------------------------------------- | ----------------------------------- | ------------------------------------------------------------------------------------------------------- | -------------- |
| 07 Send dialog (`agency-a-send-dialog`)     | No preview                          | "Preview as client" beside Cancel and Send, once a creator is ticked                                    | R.6.9          |
| Preview (`agency-a-preview`, `-preview-ad`) | No frame                            | Full page over the dialog: what the brand sees, nothing is sent or saved                                | R.6.9          |
| 12 Batch overview                           | Always the first page of a batch    | Only for two or more creators; one creator opens frame 14 directly. **Not pictured in this round**      | R.6.13         |
| 12 Batch overview, download                 | "Download all"                      | "Download N approved ads" after the Submit, where allowed                                               | R.6.15         |
| 14 Folder (`frame14-folder`, `-decided`)    | "Catalyst · 20 Oct"                 | The date whole, the agency's name shortened; under the decision "Set by <name> · <time>" and the note   | R.6.12, R.6.14 |
| 14 Folder, one creator (`folder-submitted`) | —                                   | Also carries the agency's message, the download button and the way back to the list                     | R.6.13, R.6.15 |
| 15 Player (`frame15-player`, `-decided`)    | No way to the next ad               | The creator's ads across the top with each decision; a lower player so that its buttons stay in sight   | R.6.11         |
| 15 Decision panel (`frame15-decided`)       | "Changes requested · 3 comments…"   | The same line, then who set it, when, and the note; "Change the note"                                   | R.6.14         |
| Ads list (`ads-list`)                       | No frame                            | Tabs "Batches" and "Library"; a status on every batch, the ones to review first                         | R.6.10, R.6.16 |
| P10 Library (`p10-library`)                 | Cards with creator and wave on them | Headings wave and creator; small tiles "Hook A · V1"; count; creator filter; "Download all"; "off" line | R.6.16         |
| Agency batch page (`agency-b`, `-e`)        | No frame                            | Six steps on top; a status that names the next action                                                   | R.6.5          |
| Agency ad page (`agency-c-ad`)              | No frame                            | The sent version in the PL-7 player; cards "Client" and "Internal (the client never sees this)"         | R.6.2          |
| Editor's round (`editor-round-client`)      | No frame                            | The client's marks and drawings, labelled "Client"                                                      | R.6.3, R.6.17  |

At 390 px in the portal nothing reaches past the right edge (checked by the spec). The row of ads scrolls sideways inside itself.
