# Three small fixes on `pl`, 2026-12-20: the board's card order, the Progress pop-up, the Accept box — review

**Status:** parts B and C built and committed on `pl`, **not pushed, not deployed, not walked**. Part A **stopped for a ruling**; nothing of it is built. The three ship together, in one staging deploy of their own.
**Rulings:** Pedram, 2026-12-20 (A: tech-debt 227 and 223; B: 224; C: 122).

## PROD-DATA RISK: NONE

No migration, no data command, no row written by any part. Part C is server code that will also run for **every existing board, normal campaigns included**, once `pl` is merged: it changes the ORDER in which a board's cards are answered and nothing else. One read gains a sub-query on `board_card_movements`, which has an index that starts with `card_id`.

## C. The board's card order (tech-debt 122)

**What the board did.** `board_cards.position` exists but nothing writes it: every card holds 0. A drag sends and stores only the target COLUMN; the place inside the column was never stored. On the screen a dropped card jumped to wherever the flat list had it. The server stated no order, so PostgreSQL answered in the table's physical order, which changes when a card moves.

**What it does now.** `BoardCard::scopeInColumnOrder`, used by the board read and the board reset: first the time the card entered its present column (its last movement into it; for a card that never moved there, or after a board reset, which writes no movement, the time the card was made), then the card's id. It is read inside the query that was there: no extra query (the golden test pins the count). Normal and wave boards alike.

**A dragged card** goes to the END of the column it is dropped in, at once (`useBoardStore.moveToEndOf`) and after a reload, so the two agree. A refused move puts it back where it stood. **Not the same as "exactly where it was dropped":** dropped between two cards, it goes below them. Keeping the exact spot needs the drag to send a place and the server to store it in `position`; no new column, but new behaviour. Not built.

## B. The Progress pop-up (tech-debt 224)

**How the path counts: a hit test, no bridge element.** While a pop-up opened by pointing is on screen, each pointer move is compared with where things stand (`onTheWay`, `progressCurves.ts`): on the "i", on the pop-up, anywhere a straight move between the two can touch, or within 12 px of the thin line. Nothing is laid over the page: the browser test asks which element lies under the resting pointer and gets the page's own. There is no limit on the trip. Once the pointer has left all of it, 250 ms of grace, then it closes; Escape and a click elsewhere close it at once, also from the way. Keyboard use is unchanged.

**A consequence:** resting on a step that lies on the way keeps the pop-up open. Crossing another round's "i" still opens that round instead, as before.

## A. The Accept box on a campaign for a wave: STOPPED

The order said: "If any route would STORE a fee for a wave assignment, stop." These do (read in the code, not run):

| Route on a campaign for a wave                      | Today                                                   |
| --------------------------------------------------- | ------------------------------------------------------- |
| Accept an application, hand-off flag on             | the fee is dropped silently (`WaveApplicantCandidates`) |
| Accept an application, hand-off flag **off**        | the normal path: **stores** the fee                     |
| Invite (`CampaignAssignmentController::store`)      | asks for a fee and **stores** it, flag on or off        |
| Invite again after a decline or "not selected"      | **stores** it                                           |
| Re-offer after a counter; edit offer (its own flag) | **stores** it                                           |
| The creator's counter-offer                         | **stores** the countered fee                            |

So hiding the creator's "Fee" line would hide, from an INVITED creator, a fee the agency typed and they were offered. Creator surfaces found: the assignment page (`CreatorAssignmentDetailPage.vue`), the campaigns list in both its layouts (`CreatorAssignmentsPage.vue`), and the "Listed fee" of a job, shown only when filled in (`CreatorJobsPage.vue`, `CreatorJobDetailPage.vue`). The phone app is the same screens. The brief page, the mails, the notices and the chat lines name no fee.

**Proposed English line** (the box with the hand-off flag on): "Accepting makes {name} a candidate for this campaign. They are told nothing now. They hear "Confirmed" when you send the brief, or "Not selected"."

## Tests (2026-12-20, one at a time)

Own throwaway database `ah124_boards_test` (PostgreSQL 17, container `ah124-pg17`) and, for the browser, `ah124_pl8x_e2e`, created and dropped around each run. The Docker app was not running and was started for this.

| Check                                                                                       | Result            |
| ------------------------------------------------------------------------------------------- | ----------------- |
| Pest, Boards folder, SQLite and PostgreSQL                                                  | 92 passed on each |
| Pest, `Pl61NormalCampaignUnchangedTest` (the test that failed in CI), PostgreSQL and SQLite | 7 passed on each  |
| Vitest, `src/modules/boards` and `src/modules/editing`                                      | 570 passed        |
| Browser, `pl8x-progress.spec.ts`, alone                                                     | 6 passed          |
| Larastan and Pint (Boards), `vue-tsc`, ESLint                                               | clean             |

**Break-reverts** (each restored and compared with the good copy):

| #   | Break                                                   | Red                                                    |
| --- | ------------------------------------------------------- | ------------------------------------------------------ |
| C1  | no stated order                                         | 3 of 5 on PostgreSQL                                   |
| C2  | no id as last tie-break                                 | 3 of 5 on PostgreSQL                                   |
| C3  | the first time a card entered instead of the last       | 1 of 5 on PostgreSQL                                   |
| C4  | a dropped card keeps its old place in the list (screen) | 1                                                      |
| B1  | the old 600 ms timer back                               | browser: the slow trip ("resting on the way"); unit: 2 |
| B2  | the thin line no longer counts as the way               | 1                                                      |

The first version of the PostgreSQL test stayed green under C1 and C3: it proved nothing there. It now moves rows the way a real move does, and a card enters one column twice. The first browser run failed by the test's own fault (positions measured before the page scrolled).

## Not run, not proven

The sprint's other browser specs, the applicant spec's new case, the user guide (`make.sh`, `build.sh`) and the i18n folders: after part A, before the push. The Audit, Erasure and Tenancy folders: CI. The board order was not looked at in a browser. Staging and the walk.
