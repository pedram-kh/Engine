# Keeping the matrix line

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member. Every control on this page is for all three, unless its line says otherwise. An editor cannot use the strategy.

**What it is for.** A persona's hand-written angle and the matrix line of the same cell may say different things. The box shows both, and replaces the angle with the line if asked.

**How to get there.** Messaging matrix (03-08) → "Use the matrix line" on the cell that warns.

**In this picture.** SK3 "The desk starter", "Warm in ninety seconds": the hand-written angle "Breakfast at the desk, before the first e-mail is opened." against the matrix line "The office kettle is all you need." The box is shown and not confirmed.

**The usual order.** Read both. To keep the hand-written words, press Cancel (the warning stays). To follow the matrix, press "Use the matrix line".

![Keeping the matrix line](10-agency-matrix-use-line.png)

## The numbers

1. **Cancel**: Closes the box. Both texts stay as they are, and so does the warning. Next: The matrix is as before.
2. **Use the matrix line**: The hand-written angle becomes the synced angle and says what the matrix line says; its own words are replaced, with no undo. Next: The warning is gone from the cell and from the persona (03-05).

## Not shown in this picture

- The cell without a hand-written angle, or with one that says the same: there is no button and no box.

Read from: apps/main/src/modules/strategy/components/MatrixUseLineDialog.vue, core/i18n/locales/en/app.json (app.strategy.matrix.useLine). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
