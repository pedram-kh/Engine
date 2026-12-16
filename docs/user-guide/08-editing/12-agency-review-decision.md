# Asking for changes on an ad

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member.

**What it is for.** Sends one ad back to the editor with a note. The first ad sent back opens a round of changes for the editor; the other ads of the job wait for their own decision.

**How to get there.** Review ads (08-11) → the ad → Ask for changes.

**In this picture.** On the second ad, Hook B, Ada typed what to change: the price, now only spoken at the end, is to be on screen as well, as Edna asked in the job's questions (08-08). Nothing is sent: the box is left open, and the run closes the page. (In the example Ada then sends it: 08-13.)

**The usual order.** Write what to change (or leave comments on the picture first); press Send to the editor.

![Asking for changes on an ad](12-agency-review-decision.png)

## The numbers

1. **Note for the editor**: What to change. Needed when this version has no comment; with comments it may stay empty. Next: The editor reads it at the top of the round (08-14).
2. **Cancel**: Closes the box; nothing is sent. Next: The review page, as before.
3. **Send to the editor**: Sends the ad back. Next: The ad reads "Changes requested" and its decision part says so with the note. The editor is told in the app (bell) and, for the first ad of a round, by e-mail if their settings allow it; the job is in their Revisions (08-13).

## Not shown in this picture

- No note and no comment: Send to the editor stays shut. The line under the note (in the picture) says why: "Write a note: this version has no comments, so the editor needs to know what to change."

Read from: apps/main/src/modules/editing/review/DecisionPanel.vue (the box), apps/api/app/Modules/Editing/Services/EditingReview.php (what a change opens), apps/api/app/Modules/Editing/Services/EditingNotifier.php. The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
