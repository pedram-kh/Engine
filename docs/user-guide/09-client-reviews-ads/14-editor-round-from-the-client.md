# The editor's round from the client

Reader: the editor · computer width (1600) · 2 pictures (a, b), the numbers continuing

**Who uses it.** The editor of the job (here Edna). The agency sees the same round from the job's review page. The client never sees this page, and the editor never sees the client's names.

**What it is for.** A revision round opened by the client's feedback: the ads the brand asked changes on, the agency's note, the client's comments under "From the client" (each to tick when done, or to ask the agency about), and the agency's internal comments. The editor uploads a new version of each ad sent back and resubmits.

**How to get there.** Editor → Revisions → the job (or the bell).

**In this picture.** Round 2 of the job (round 1 was the agency's own, in stage 08). Ada sent Vera's change on Hook A to Edna with a note. Under "From the client", Vera's comment at 0:02 with its drawing, labelled "Client"; under Comments, Ada's internal comment at 0:01. Hooks B and C are approved and locked. No new version yet, so Resubmit is shut.

**The usual order.** Read the note and the comments; tick each client comment when done; upload the new version; Resubmit.

## Picture a: The round: the ads, the player, the agency's note and the client's comments

![The editor's round from the client, picture a](14a-editor-round-from-the-client.png)

1. **Revisions**: The path to this page; "Revisions" goes back to the list of rounds. Next: Revisions opens (08-13).
2. **Resubmit**: Sends the new versions to the agency. Shut until every ad sent back has a new version. Next: The agency reviews them; its batch reads "New version to review" (09-01).
3. **Job brief and files**: The job's page: the script, the clips, the brand kit, the files and Questions. Next: The job's page opens (08-08).
4. **A version**: The versions of the ad; "Sent back" marks the one the comments are on. Next: The player shows that version.
5. **Hook A**: The ads of the job: the one sent back marked "Changes requested", the approved ones locked. Next: That ad shows here.
6. **Done**: Ticks the client's comment as done. Only the agency and the editor see the tick. Next: The comment is struck through.
7. **The client's comment**: Moves the player to the comment's moment and shows the client's drawing. Next: The player stops at 0:02 with the red box.
8. **Ask the agency**: A question about the client's comment, to the agency only. The client never sees it. Next: A box opens under the comment, with Send; the agency answers there.
9. **The timeline**: Drag to a moment. The marks on it are the comments, the client's in their own colour. Next: The picture moves to that moment.
10. **Play**: Plays or pauses the ad. Next: The ad plays; pressed again, it stops where it is.
11. **One frame back**: Steps back one frame, to find the exact moment. Next: The picture moves one frame back.
12. **One frame on**: Steps forward one frame. Next: The picture moves one frame on.
13. **Speed (1.0x)**: The playing speed; each press moves to the next speed. Next: The ad plays at that speed.
14. **Full screen**: Shows the ad over the whole screen. Next: The player fills the screen; Escape comes back.

## Picture b: Under the player: the ad sent back, and the upload of its next version

![The editor's round from the client, picture b](14b-editor-round-from-the-client.png)

15. **The ad's picture**: The current version of the ad sent back, small, with its length. Next: The player above shows it.
16. **Upload V2**: Uploads the next version of this ad, the one with the client's changes. Next: The computer's file window opens; the upload runs with a bar and Cancel. Then the ad reads "New version uploaded" and Resubmit counts it.
17. **Play (a version)**: Plays that version in the player above. Next: The player shows that version.
18. **Download (a version)**: Downloads that version. Next: The browser saves the file.

## Also on this screen

- **Hook B and Hook C**: Each shows that ad; both are approved and locked.
- **The marks on the timeline**: One mark for each comment: the client's (CL, never with a name) and the agency's. Pressing a mark moves the player to that comment's moment.
- **All, Open and Done (above the comments)**: Show all the agency's comments, the open ones, or the ones ticked as done; each with its count.
- **The moment and Reply on Ada's internal comment**: The moment moves the player there; Reply answers the agency.

## Not shown in these pictures

- A round opened by the agency (stage 08): the line "Sent back by …" instead of "Changes asked by the client …", and no "From the client".
- After the new version is uploaded: replies close on the old version; Resubmit opens.

Read from: apps/main/src/modules/editing/pages/EditorRevisionPage.vue, core/i18n/locales/en/app.json (app.editing.revisions, app.editing.client.editor). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
