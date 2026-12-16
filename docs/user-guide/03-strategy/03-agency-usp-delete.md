# Deleting a USP

Reader: the agency · computer width (1600)

**Who uses it.** An admin or a manager, when personas, cells or concepts use the USP (as here). A staff member may delete only a USP nothing uses; on one in use the box says why and has only Close.

**What it is for.** Before a USP is deleted, the box lists everything that goes with it: the matrix cells and angles built on it, and the concepts that carry it.

**How to get there.** USPs (03-01) → the menu of a card (…) → Delete.

**In this picture.** Ada deletes "Warm in ninety seconds": five places use it. Three cells (SK1 Priority, SK2 Support, SK3 Priority), SK3's hand-written angle, and the concept "The kettle race". The box is shown and not confirmed: nothing is deleted.

**The usual order.** Read the list; Cancel if something on it is still wanted; otherwise press the red button.

![Deleting a USP](03-agency-usp-delete.png)

## The numbers

1. **Cancel**: Closes the box. Nothing is deleted. Next: The USPs are as before.
2. **Delete and clear 5 items**: Deletes the USP and clears the five places listed: the cells are emptied, the angles removed, and the concept loses the USP's chip. An approved concept that carried it goes back to "Awaiting client". There is no undo. Next: The box closes and the card is gone. Nobody is told.

## Not shown in this picture

- A USP nothing uses: "No persona uses this USP." and the button reads Delete.
- Only angles use it: the button reads "Delete and remove n angles".
- Someone changed the matrix while the box was open: "The list changed while this was open. Check it and confirm again."

Read from: apps/main/src/modules/strategy/components/UspDeleteDialog.vue, strategy/components/StrategyConfirmDialog.vue, core/i18n/locales/en/app.json (app.strategy.usp.delete). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
