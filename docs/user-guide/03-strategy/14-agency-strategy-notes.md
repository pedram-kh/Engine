# The notes of a step

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member. Only the author edits a note; the author, an admin or a manager deletes one. The client never sees notes.

**What it is for.** Each step has its own internal notes, one thread per market: questions and answers of the team about the strategy. On USPs, Personas and Concepts they stand in a panel beside the step; on the matrix they open in this sheet.

**How to get there.** Messaging matrix (03-08) → "Notes (4)" above the table. On the other steps: the Notes panel, or its expand button.

**In this picture.** Four notes on Slovakia's matrix: Ada's on the order of the matrix; Max's question on SK2 with Ada's reply under it; and Sam's question on SK3's hand-written angle (03-10). Ada, an admin, may delete Max's and Sam's notes but edit only her own.

**The usual order.** Read the thread; Reply under a question; write a new note at the bottom and press Add note.

![The notes of a step](14-agency-strategy-notes.png)

## The numbers

1. **Expand notes**: Makes the sheet twice as wide, for a long thread; the same button makes it narrow again. Next: The sheet widens.
2. **Close**: Closes the sheet; Escape does the same. Next: The matrix is shown alone.
3. **Reply, Edit, Delete**: Under each note: Reply answers it (a box opens under it: "Reply to this note (internal, the client never sees it)"; a reply has no replies of its own). Edit changes the words of your own note in place, with Save and Cancel; the note then reads "edited". Delete removes the note for everyone, after a box asks "Delete this note?"; there is no undo. Next: The reply or the change is listed at once, with your name and the time.
4. **Add a note…**: A new note, at most 2000 characters. Next: Add note can be pressed once something is typed.
5. **Add note**: Adds the note at the end of the thread. Nobody is told; the team sees it when they open the notes. Next: The note is listed with your name and the time; the count on "Notes" goes up.

## Also on this screen

- **Reply, Edit and Delete on the other notes**: The same under each note: Reply on a note that is not a reply; Edit on your own notes only; Delete on every note for an admin or a manager.
- **Delete**: Asks first, in the box "Delete this note?" ("The note is removed for everyone. This cannot be undone."); Cancel there keeps the note.

## Not shown in this picture

- No note yet: "No notes yet."
- Too long: "A note can be at most 2000 characters." A full thread: "This thread already holds the most notes it can (100). Delete one to add another."
- Loading failed: "Notes could not be loaded." and "Try again".
- A note of someone who has left the agency: "Former member" in place of the name.

Opened in the run, to check that they still open, and closed again: "Delete" (of these, "Delete" only to the confirm box, then cancelled).

Read from: apps/main/src/modules/strategy/components/NotesSheet.vue, strategy/components/NotesThread.vue, strategy/components/NotesPanel.vue, core/i18n/locales/en/app.json (app.strategy.notes), apps/api/app/Modules/Strategy/Notes/NoteController.php. The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
