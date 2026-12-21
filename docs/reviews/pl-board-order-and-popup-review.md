# Three small fixes on `pl`, 2026-12-20: the board's card order, the Progress pop-up, the Accept box — review

**Status:** A, B and C built and committed on `pl`, **pushed at `e2a44d96`, CI 50760916379 green (2026-12-21); not deployed, not walked**. They go to staging together with the next build, in one deploy (Pedram, 2026-12-21).
**Rulings:** Pedram, 2026-12-20 (A: tech-debt 227 and 223; B: 224; C: 122) and 2026-12-21 (A: the small version; C: a dropped card at the bottom of its column is accepted).

## PROD-DATA RISK: NONE

No migration, no data command, no row written by any part. Part C is server code that will also run for **every existing board, normal campaigns included**, once `pl` is merged: it changes the ORDER in which a board's cards are answered and nothing else. The board read gains two sub-queries on `board_card_movements`, which has an index that starts with `card_id`.

## C. The board's card order (tech-debt 122)

**What the board did.** `board_cards.position` exists but nothing writes it: every card holds 0. A drag sends and stores only the target COLUMN; the place inside the column was never stored. On the screen a dropped card jumped to wherever the flat list had it. The server stated no order, so PostgreSQL answered in the table's physical order, which changes when a card moves.

**What it does now.** `BoardCard::scopeInColumnOrder`, used by the board read and the board reset: first the time the card entered its present column (its last movement into it; for a card that never moved there, or after a board reset, which writes no movement, the time the card was made), then the movement that brought it there (movement times are whole seconds, so two cards dropped within one second tie), then the card's id. It is read inside the query that was there: no extra query (the golden test pins the count). Normal and wave boards alike.

**A dragged card** goes to the END of the column it is dropped in, at once (`useBoardStore.moveToEndOf`) and after a reload, so the two agree. A refused move puts it back where it stood. **Not the same as "exactly where it was dropped":** dropped between two cards, it goes below them. Keeping the exact spot needs the drag to send a place and the server to store it in `position`; no new column, but new behaviour. Not built: tech-debt 229.

**Seen in a real browser (2026-12-21,** `Pl62WalkSeeder`'s world, a throwaway script, not kept**):** on a normal board and on a wave board, cards dropped at the TOP of a column went to its bottom at once and stood there after two reloads. The look found two faults in the first build, both fixed: a **refused** card (a creator who has not accepted, dropped on Selected) came back at the top of its column, because the drag library had already taken it out of the list its old place was read from; and two cards dropped within one second changed places after a reload.

## B. The Progress pop-up (tech-debt 224)

**How the path counts: a hit test, no bridge element.** While a pop-up opened by pointing is on screen, each pointer move is compared with where things stand (`onTheWay`, `progressCurves.ts`): on the "i", on the pop-up, anywhere a straight move between the two can touch, or within 12 px of the thin line. Nothing is laid over the page: the browser test asks which element lies under the resting pointer and gets the page's own. There is no limit on the trip. Once the pointer has left all of it, 250 ms of grace, then it closes; Escape and a click elsewhere close it at once, also from the way. Keyboard use is unchanged.

**A consequence:** resting on a step that lies on the way keeps the pop-up open. Crossing another round's "i" still opens that round instead, as before.

## A. The Accept box on a campaign for a wave (tech-debt 223 and 227)

**Ruling (2026-12-21): the small version.** Built for a campaign for a wave with the hand-off flag on, the server's own rule (`WaveWording::applies`); with the flag off, and on every normal campaign, the box is the one it was.

- **No fee field.** The box's other offer fields ("per", the description, the attachment) are gone there too: the server reads none of them on this path (`AcceptApplicationRequest`), so what was typed vanished as the fee did. Only `acknowledged` is sent. The ruling named the fee only; Pedram approved the rest on 2026-12-21.
- **The sentence**, as ruled: "Accepting makes {name} a candidate for this campaign. They are not told now. They are told "Confirmed" when you send the brief, or "Not selected" if you decide against them."
- **Two words beside it that would have contradicted it:** the button reads "Accept" (an existing text) instead of "Send offer", and the message after it "{name} is now a candidate." (new) instead of "Offer sent to {name}." Not in the ruling's words; approved by Pedram on 2026-12-21.
- **The creator's "Fee" line** is not drawn on a campaign for a wave where no fee is stored: the assignment page and the campaigns list, in the web and the phone layout. Where a fee was offered it stays, and normal campaigns are unchanged.
- **No server code.** Two new texts in 24 languages, English by hand, 23 machine-written and not read by a native speaker; each quotes the very words of the creator's status chips.

**Not changed, by the ruling (tech-debt 228).** Routes that store a fee on a campaign for a wave (read in the code, not run): the invite, the invite again after a decline or "not selected", the new offer after a counter, the edited offer (its own flag), the creator's counter-offer, and Accept with the hand-off flag off. The "Listed fee" of a job is the campaign's own and shows only when filled in.

**An edge that stays:** if the hand-off flag is turned OFF after such an accept, the creator's page reads "Fee: —" again: with the flag off the server no longer marks the row as a wave's.

## Tests (2026-12-20 and 21, one at a time)

Own throwaway databases in the container `ah124-pg17` (PostgreSQL 17): `ah124_boards_test`, and one `ah124_*_e2e` per browser run, created and dropped around it. The Docker app was not running on 2026-12-20 and was started for this.

| Check                                                                                                           | Result                                                                                                   |
| --------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------- |
| Pest, Boards folder, SQLite and PostgreSQL                                                                      | 93 passed on each                                                                                        |
| Pest, `Pl61NormalCampaignUnchangedTest` (the test that failed in CI), PostgreSQL and SQLite                     | 7 passed on each                                                                                         |
| Vitest `apps/main`: campaigns, creators, boards, strategy, the whole `src/core/i18n`, `tests/unit/architecture` | 3373 passed; boards again after the last fix, 199 passed; creators again after the space fix, 600 passed |
| Vitest, `src/modules/editing` (2026-12-20)                                                                      | passed                                                                                                   |
| Browser, each alone: `pl62-applicant` (with the new case), again after the space fix                            | 7 passed                                                                                                 |
| `pl61`, `pl62`, `pl63`                                                                                          | 16, 18, 19 passed                                                                                        |
| `pl91-limits`, `pl91-drafts`, `pl92-concepts`, `pl92-scripts`                                                   | 4, 15, 6, 10 passed                                                                                      |
| `pl8x-progress` (2026-12-20)                                                                                    | 6 passed                                                                                                 |
| Larastan and Pint (Boards), `vue-tsc`, ESLint, Prettier                                                         | clean                                                                                                    |

The browser specs of PL-6 and PL-9 ran before the last two board fixes; no spec of theirs drags a card. The boards' own tests and the browser look ran after. The space fix (a text on two creator pages) came last; of the browser specs only `pl62-applicant` ran after it.

**Break-reverts** (each restored and compared with the good copy):

| #      | Break                                                                  | Red                                                                                  |
| ------ | ---------------------------------------------------------------------- | ------------------------------------------------------------------------------------ |
| A1     | the box never knows a wave                                             | 3 wave tests (and 3 beside them, their boxes left open)                              |
| A2     | the flag is not asked                                                  | "flag off: the box is the normal one" (and 2 beside it)                              |
| A3     | the campaign type is not asked                                         | "a normal campaign, flag on" (and 1 beside it)                                       |
| A4     | a fee error of the server is not said                                  | 1 (and 3 beside it). **Green at first: the test's own error had no text; corrected** |
| A5     | the Fee line always drawn                                              | 3                                                                                    |
| A6     | the Fee line hidden on every wave row                                  | 3                                                                                    |
| A7     | the Fee line hidden on normal rows without a fee                       | 3                                                                                    |
| A8, A9 | the board's column, the Applications tab do not pass the campaign type | 1, 2                                                                                 |
| A10    | the German sentence names the creator twice                            | 1                                                                                    |
| A11    | the space after the dot lost, page and list                            | 4                                                                                    |
| C1     | no stated order                                                        | 3 of 6 on PostgreSQL                                                                 |
| C2     | no id as last tie-break                                                | 3 of 6 on PostgreSQL                                                                 |
| C3     | the first time a card entered instead of the last                      | 1 of 6 on PostgreSQL                                                                 |
| C4     | a dropped card keeps its old place in the list (screen)                | 1                                                                                    |
| C5     | the old place read from the list the drag library edits                | 1                                                                                    |
| C6     | no movement as tie-break                                               | 1 of 6 on PostgreSQL                                                                 |
| B1     | the old 600 ms timer back                                              | browser: the slow trip ("resting on the way"); unit: 2                               |
| B2     | the thin line no longer counts as the way                              | 1                                                                                    |

The first version of the PostgreSQL test stayed green under C1 and C3: it proved nothing there. It now moves rows the way a real move does, and a card enters one column twice.

## The user guide

`make.sh` (every screen, 2026-12-21): exit 0, 558 s. 85 pictures differ from the committed ones. Each was compared with its old self by a program, and every spot that changed was read, old beside new; five pictures were read whole (02-09a, 07-10 before and after its fix, 07-12, 10-02). The differences are dates, times, a record's id, a badge colour that follows a random id, and column widths that follow the dates. One text changed by hand: 02-09, "Accept" ("it asks for no fee, and says she is not told now").

**The comparison found a fault of part A, fixed:** on a creator's page WITH a fee the line read "Oatvane ·Fee: €850.00": the space after the dot was lost, on the page and in the web's list, for normal campaigns too. The unit tests had not seen it: they looked for "Fee:" and "Acme ·" apart. They now look for the whole "Acme · Fee:" (break-revert A11). Picture 07-10 was taken again alone (`UG_ONLY=07-10`, exit 0) and read.

`build.sh`: the four PDFs are built (85, 7, 13 and 28 screens); exit 3, the locked site not built, because it needs Pedram's password. **Pedram rebuilds the site.**

## Not run, not proven

Not run here, green in CI 50760916379: the Audit, Erasure and Tenancy folders and the browser specs not named above. Not proven: The phone app itself (its layout was seen in a 390 px browser). The 23 translations by a native speaker. Staging and the walk.
