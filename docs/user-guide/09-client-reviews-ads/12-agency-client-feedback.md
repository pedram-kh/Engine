# One ad of a batch, with the client's feedback

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team. An admin or a manager sends to the client, sends again, withdraws and sends the client's changes to the editor; a staff member sees the same page without those buttons, with the line "Only an admin or a manager can change this batch." An editor never sees it.

**What it is for.** The ad the brand judged, with two conversations beside it, never mixed: the client's (the brand sees it, and the agency's replies) and the internal one (the client never sees it), for the editor. Internal comments written while the client's changes wait go to the editor with "Send to editor" (09-13).

**How to get there.** A batch (09-04 or 09-13) → "Open in the player", or "Client conversation" under an ad of the feedback.

**In this picture.** Hook A of "Mira · first look". Vera asked for changes with a note and a comment at 0:02 with a red box; Ada replied to her. Ada also wrote to Edna in the internal conversation at 0:01. Nothing is sent to Edna yet.

**The usual order.** Read the client's comments; reply to the brand where needed; write to the editor in the internal conversation; then "Send to editor" on the batch (09-13).

![One ad of a batch, with the client's feedback](12-agency-client-feedback.png)

## The numbers

1. **Back to the batch**: Back to the batch. Next: The batch opens (09-13).
2. **Hook A**: The ads of the batch, each with the brand's decision. Pressing one opens it here. Next: That ad opens on this page.
3. **The client's comment's moment**: Moves the player to the comment's moment and shows the client's drawing. Next: The player stops at 0:02 with the red box.
4. **Reply to the brand**: A reply to the client's comment. The brand sees it in the portal, under the comment, with the agency's name. Next: A box opens under the comment, with Send.
5. **Your comment (for the editor)**: A comment for the editor at the paused moment. Only the agency and the editor read it. Next: It is kept in the internal conversation and goes to the editor with "Send to editor".
6. **Draw**: Draw on the picture to show the editor what you mean (on a computer; not on a phone). Next: Drawing tools appear over the video; the drawing goes with the comment.
7. **Comment**: Saves the internal comment. Next: It appears in the internal conversation.
8. **The timeline**: Drag to a moment. The marks on it are the comments, the client's in their own colour. Next: The picture moves to that moment.
9. **Play**: Plays or pauses the ad. Next: The ad plays; pressed again, it stops where it is.
10. **One frame back**: Steps back one frame, to find the exact moment. Next: The picture moves one frame back.
11. **One frame on**: Steps forward one frame. Next: The picture moves one frame on.
12. **Speed (1.0x)**: The playing speed; each press moves to the next speed. Next: The ad plays at that speed.
13. **Full screen**: Shows the ad over the whole screen. Next: The player fills the screen; Escape comes back.

## Also on this screen

- **Hook B and Hook C**: Each opens that ad here.
- **The marks on the timeline**: One mark for each comment, with its writer's initials (the client's in their own colour). Pressing a mark moves the player to that comment's moment.
- **The moment, Edit, Remove and Reply on Ada's internal comment**: The moment moves the player there; Edit and Remove are for the comment's writer, while it is not yet with the editor; Reply answers inside the agency.

## Not shown in this picture

- An ad the brand approved: the internal conversation is closed ("You can write to the editor here while the client's changes wait to be sent.").
- After "Send to editor": the internal comments are with the editor; a link opens the agency review of the job.

Read from: apps/main/src/modules/editing/pages/ClientBatchAdPage.vue, core/i18n/locales/en/app.json (app.editing.client.ad, .feedback), apps/api/app/Modules/Editing/Services/ClientFeedbackWaiting.php (when internal comments may be written). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
