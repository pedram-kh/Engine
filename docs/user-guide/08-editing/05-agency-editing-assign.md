# Giving a job to an editor

Reader: the agency · computer width (1600)

**Who uses it.** An admin or a manager of the agency. A staff member opens the same window with View: everything shown, nothing to change.

**What it is for.** One job's window: who edits it, by when, the agency's notes for the editor, and the questions the editor asks about this job.

**How to get there.** The wave's page → Editing → Manage on the job's row (08-04).

**In this picture.** Mira's job is ready and in the open pool. Ada chose Edna Editor in the list; she has not pressed Assign. Nothing is saved: the window is left open, and the run closes the page. (In the example Ada then assigns it: the pilot 08-08 starts from there.)

**The usual order.** Choose the editor and press Assign; set a due day and notes if needed, each with its Save.

![Giving a job to an editor](05-agency-editing-assign.png)

## The numbers

1. **Close (the cross)**: Closes the window. What was not saved is lost. Next: The Editing tab, as before.
2. **Choose an editor**: The agency's editors. With none yet, the list says "This agency has no editors yet. Invite one from Team." (08-01). Next: A list of the editors opens under the field.
3. **Assign**: Gives the job to the chosen editor. Shut until an editor is chosen. On a job that has an editor it reads Reassign. Next: The job leaves the open pool and is the editor's; the editor is told in the app (bell) and by e-mail if their settings allow it. A job taken from an editor is told to that editor too (bell).
4. **Due day**: The day the job's ads are due. It starts from the wave's setting (08-04). Next: Kept when the Save beside it is pressed; the editor sees it on the job.
5. **Save (the due day)**: Saves the due day. Next: "Saved." shows in the window.
6. **Notes for the editor**: Anything the editor should know about this job, beside the script and the settings. Next: Kept when the Save under it is pressed; the editor reads them on the job page.
7. **Save (the notes)**: Saves the notes. Next: "Saved." shows in the window.
8. **Expand (the questions)**: Opens the job's questions in a tall panel at the side, for a long thread. Next: The panel opens at the side; Escape closes it.
9. **The questions thread**: The thread between the agency and the job's editor: the editor's questions and the agency's answers (the same thread as on the editor's job page, 08-08). Empty until someone writes. Next: Send puts the message in the thread.
10. **Send**: Sends the message. Shut while the field is empty. Next: It appears in the thread with the time; the job's editor is told in the app (bell).

## Not shown in this picture

- A staff member: the editor, the due day and the notes are read only.

Opened in the run, to check that they still open, and closed again: 2, 8.

Read from: apps/main/src/modules/editing/components/EditingJobPanel.vue, editing/components/EditingQuestions.vue, EditingQuestionsThread.vue, editing/pages/WaveEditingPage.vue (the window), apps/api/app/Modules/Editing/Services/EditingNotifier.php (who is told), core/i18n/locales/en/app.json (app.editing.agency). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
