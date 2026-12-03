# PL-6.1 design differences (walk fix F8, ruling 10)

Figma file `lYy90qzKk029vjoVCPExs2`, page STRATEGY & SCRIPT WRITING.

## What the frames are

12a to 12j are the creator **scripts** flow, mobile, 390 wide: 12a New script arrives (lock screen), 12b My scripts dashboard, 12c New script first open, 12d Script overview, 12e Line detail, 12f Hook detail, 12g Add clip, 12h Upload slot states, 12i Submitted for review, 12j Changes requested.

**None of them is an invitation card, a candidate detail, or a not-selected screen.** I also searched the frame names on the other three pages (Client Portal, Video Editing, and this one) for "invit", "candidate", "not selected", "assignment", "offer": no creator frame exists for those screens (the only "invite" frames are the portal and client emails). So there is nothing to compare the three PL-6.1 creator screens against, screen for screen.

I read 12b and 12j with `get_design_context` (screenshot and code) as the nearest creator references, and opened the built screens at 390: invitation (`c2`), candidate detail (`c4`), not-selected list card (`c8`), not-selected job page (`c9b`).

## Difference table

| #   | Item                                                        | Frame (12b / 12j)                                                  | Built                                                                                                              | Kind       | Action                                                                                                       |
| --- | ----------------------------------------------------------- | ------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------ | ---------- | ------------------------------------------------------------------------------------------------------------ |
| 1   | Screens for invitation card, candidate detail, not-selected | none                                                               | built from the existing creator pages                                                                              | FUNCTIONAL | Pedram: say whether a design should be drawn; nothing was changed                                            |
| 2   | Status chip position                                        | a coloured chip next to the title ("New", "2 re-films")            | a chip at the top right of the card ("Invited", "Not selected")                                                    | VISUAL     | not changed: no frame shows these states, and the chip placement is shared with every other card in the list |
| 3   | Tonal banner with a coloured title                          | red tonal box, red title, then text (12j "2 clips need a re-film") | the not-selected box is neutral (grey border, white title); the job-page notice is the blue info alert             | VISUAL     | not changed: "not selected" is not an error, red would say it is; Pedram to rule                             |
| 4   | Bottom bar                                                  | My scripts, Messages, Payments, Profile                            | Dashboard, Job Posts, Invitations, Messages, More                                                                  | FUNCTIONAL | none: the Payments tab (12b) is dropped by ruling                                                            |
| 5   | "Concept approved" push (12a)                               | a lock-screen push                                                 | not built                                                                                                          | FUNCTIONAL | dropped by ruling                                                                                            |
| 6   | Back-translation (13)                                       | present in the file                                                | not built                                                                                                          | FUNCTIONAL | dropped by ruling                                                                                            |
| 7   | Wave invitation text                                        | n/a                                                                | "You're invited as a candidate for ... subject to the brand's approval." (button row: Accept, View brief, Decline) | FUNCTIONAL | none                                                                                                         |
| 8   | Chat line shown to a creator                                | n/a                                                                | "Accepted as a candidate, subject to the brand's approval." stays in the creator's chat (ruling C)                 | FUNCTIONAL | none                                                                                                         |

## Seen in the screenshots, not part of the frames

- Agency board at 390 (`a9b`): the "Invite creators" button sits over the campaign's status chips in the header. This is in the shared campaign header, not in PL-6.1. Not changed.
- Agency Creators tab (`a9`): creators told "not selected" read "Cancelled" in that list (only the board and the strategy step say "Not selected"). Not part of the asked fixes; listed for Pedram.

**The invitation, candidate and not-selected screens have no frame in Figma, so nothing could be compared; they were built from the existing creator pages.**
