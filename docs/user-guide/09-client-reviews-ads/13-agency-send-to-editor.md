# Sending the client's changes to the editor

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team. An admin or a manager sends to the client, sends again, withdraws and sends the client's changes to the editor; a staff member sees the same page without those buttons, with the line "Only an admin or a manager can change this batch." An editor never sees it.

**What it is for.** Once the brand has sent feedback, the batch shows it under "The brand's feedback": who sent it, the decisions, the notes, and the conversations of each ad. "Send to editor" gives the editor the ads the brand asked changes on, with their comments, a note of the agency for each if wanted, and the internal comments.

**How to get there.** Wave → Editing → Deliverables → the batch (or the bell: "Feedback received").

**In this picture.** Vera sent her feedback: 2 approved, 1 change requested (Hook A, with her note). Ada has pressed "Send to editor": the note box for Hook A is open and empty. Nothing is sent: the run leaves it so.

**The usual order.** Read the feedback; reply to the brand on the ad's page if needed (09-12); press Send to editor, add a note, Send to editor.

![Sending the client's changes to the editor](13-agency-send-to-editor.png)

## The numbers

1. **Back to the deliverables**: Back to the wave's deliverables. Next: The deliverables open (09-01).
2. **Allow downloads of approved ads**: As on 09-04. Next: Saved at once. Who: An admin or a manager.
3. **Preview as client**: As on 09-04. Next: The preview opens over the page.
4. **Open in the player**: Opens the ad as the brand judged it, with both conversations (09-12). Next: The ad's page opens.
5. **Note for the editor (optional)**: A note to the editor on this ad. Shown only on the ads the brand asked changes on. Next: It goes with the ad when Send to editor is pressed.
6. **Client conversation**: The ad's conversation with the brand; the number counts its comments. Next: The ad's page opens at the client's conversation (09-12).
7. **Internal conversation**: The ad's internal conversation, for the editor. The client never sees it. Next: The ad's page opens at the internal conversation (09-12).
8. **Cancel**: Closes the note boxes; nothing is sent. Next: "Send to editor" is offered again.
9. **Send to editor**: Sends the changes to the editor: a revision round opens on the job, with the brand's comments (labelled "Client", without a name), the notes and the internal comments. Next: The batch reads "With the editor"; the feedback says "Sent to the editor … by Ada Admin". The editor is told (bell and e-mail) and works on it (09-14). Who: An admin or a manager.

## Also on this screen

- **Open in the player, on the other ads**: The same, for each ad.
- **Client conversation, on the other ads**: The same, for each ad.
- **Internal conversation, on the other ads**: The same, for each ad.

## Not shown in this picture

- No change asked: there is no "Send to editor"; the agency sends nothing to the editor.
- Sent: "Sent to the editor … by …" under the feedback; the status reads "With the editor", then "New version to review" once the editor resubmits (09-01).

Opened in the run, to check that they still open, and closed again: 3.

Read from: apps/main/src/modules/editing/pages/ClientBatchPage.vue, apps/api/app/Modules/Editing/Services/ClientAdFeedback.php (sendToEditor). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
