# A cell of the matrix

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member. Every control on this page is for all three, unless its line says otherwise. An editor cannot use the strategy.

**What it is for.** The small editor of one cell: how much the USP matters to the persona, why, and the line to lead with.

**How to get there.** Messaging matrix (03-08) → a cell.

**In this picture.** The cell of "Warm in ninety seconds" for SK2 "The early shift worker": Support, the rationale "There is a tap and no kitchen." and the line "Hot water is all the corridor has. It is enough."

**The usual order.** Pick the level; write the rationale and the line; press "Save and next" to go on to the next cell.

![A cell of the matrix](09-agency-matrix-cell.png)

## The numbers

1. **Level**: Priority (lead with this), Support (worth including) or Low (not the motivator). Priority and Support need a message line; their line becomes the persona's angle. Next: The choice is marked; nothing is saved until Save.
2. **Rationale**: Why the USP matters this much to this persona, at most 140 characters. For the team: it is never sent to the AI service. Next: Shown at the top of the cell.
3. **Message line**: The line to lead with, at most 140 characters. Next: Shown in the cell, and as the persona's synced angle (03-05).
4. **Save**: Saves the cell. Next: The editor closes; the cell, the persona's angle and the market's count change for everyone.
5. **Save and next**: Saves the cell and opens the next one. Next: The next cell's editor opens.
6. **Cancel**: Closes the editor; Escape does the same. Nothing is saved. Next: The cell is as before.
7. **Clear cell**: Empties the cell at once, with no box to confirm: its level, its rationale and its line, and the persona's synced angle with it. Next: The cell is empty and the market counts one cell fewer.

## Not shown in this picture

- Priority or Support with no line: "Add a message line to save a Priority or Support cell." and Save is shut.
- An empty cell whose persona has a hand-written angle on the USP: the line is filled with it ("Prefilled from the manually added angle. Saving does not change that angle.").
- On a narrow screen, the editor opens as a sheet from the bottom.

Read from: apps/main/src/modules/strategy/components/MatrixCellEditor.vue, core/i18n/locales/en/app.json (app.strategy.matrix.editor). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
