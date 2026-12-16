# The messaging matrix

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member. Every control on this page is for all three, unless its line says otherwise. An editor cannot use the strategy.

**What it is for.** Step 3: one table per market, the USPs down the side and the personas across. Each cell says how much that USP matters to that persona (Priority, Support or Low), why, and the line to lead with. The line of every Priority and Support cell becomes the persona's angle (03-05), and the concepts and scripts take it from there.

**How to get there.** Strategy & Scripts → step "Messaging matrix", then the market's tab.

**In this picture.** Slovakia's nine cells are all set ("9/9"). The cell of "Warm in ninety seconds" for SK3 says "The office kettle is all you need.", while SK3's hand-written angle on that USP says something else, so the cell warns and offers "Use the matrix line". Four notes are written on this matrix (03-14).

**The usual order.** Fill the cells one by one (03-09), USP by USP, with "Save and next"; settle any warning about a hand-written angle (03-10); talk it over in the notes (03-14); then Mark as complete.

![The messaging matrix](08-agency-matrix.png)

## The numbers

1. **Back to wave**: Back to the wave page. Next: The wave page opens (02-06).
2. **Preview as client**: Shows the strategy as Oatvane's people would see it in the portal. Nothing is saved or sent from the preview. Next: The preview opens (04-04).
3. **Share with client**: Opens the sheet that says which parts of the wave Oatvane's people can see in the portal. Until something is shared there, the client sees nothing of this page. Next: The sheet opens at the side (04-01). Who: Changing what is shared: an admin or a manager only. A staff member sees the sheet but cannot change it.
4. **Strategy steps**: The six steps of the strategy, each with how far it is: USPs, Personas, Messaging matrix, Concepts, then Creators and Scripts (stage 05). Pressing a step opens it. A step marked complete shows a tick. Next: That step opens on this page.
5. **Notes (4)**: The matrix's internal notes; the number is how many there are. The client never sees them. Next: The notes open in a sheet at the side (03-14).
6. **Mark as complete**: Says the matrix of this market is done. With every cell set it is marked at once, with no box; with empty cells a box asks first ("n of 9 cells are not set."). It locks nothing. Next: The bar reads "Complete" with your name and the date.
7. **Slovakia**: The market whose matrix is shown. "9/9" is how many of its cells are set. Next: The step shows that market's part. A wave with several markets has a tab for each.
8. **Countries in Slovakia**: Lists the countries the market covers. Next: A small list opens; a click outside closes it.
9. **AI draft**: Asks the AI for drafts for the empty cells of this market. Nobody sees a draft until someone of the team accepts it; it then becomes an ordinary item of the step. Next: A box says what is sent to the AI service and asks to confirm (stage 10).
10. **A cell (Warm in ninety seconds, SK1)**: Opens the cell to set its level, its rationale and its message line. Next: A small editor opens at the cell (03-09).
11. **Use the matrix line**: Shown on a cell whose persona has a hand-written angle on the same USP that says something else. It replaces the angle's words with the cell's line, after a box asks. Next: The box "Use the matrix line?" opens (03-10).

## Also on this screen

- **Record on the client's behalf**: Writes down the client's answer to this section when it came by phone or in a meeting (04-12). An admin or a manager only.
- **Show history and Comments**: The client's earlier answers to this section, and the comments the client and the agency write on it. Both stay empty until the section is shared with the client (stage 04).
- **The other cells**: Each opens its own editor, as the first one does (03-09).

## Not shown in this picture

- No USPs yet: "No USPs yet" and "Add the selling points of this wave in step 1, then fill the matrix.", with a button to step 1.
- No personas in the market: a button "Add personas" to step 2.
- A cell whose persona already has a hand-written angle that says the same: "This persona already has a manually added angle on this USP. It is kept as written."
- More personas: the table grows to eight columns and scrolls sideways, the USP column staying in place.

Opened in the run, to check that they still open, and closed again: 3, 8, 9.

Read from: apps/main/src/modules/strategy/components/MatrixStep.vue, strategy/components/MatrixTable.vue, strategy/components/MatrixCell.vue, strategy/components/MatrixPersonaHeader.vue, strategy/matrixLogic.ts (manualNote), core/i18n/locales/en/app.json (app.strategy.matrix). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
