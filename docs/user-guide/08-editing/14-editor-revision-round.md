# A round of changes

Reader: the editor · computer width (1600) · 2 pictures (a, b), the numbers continuing

**Who uses it.** The editor the job is given to. An editor sees only their own jobs and the open pool, never the agency's brands, campaigns or creators.

**What it is for.** One job sent back: its ads (the ones sent back marked, the approved ones locked), the player with the comments and drawings of the version sent back, the reviewer's note, and the upload of the next version. Resubmit sends the job back to the agency once every ad sent back has a new version.

**How to get there.** Revisions (08-13) → the job; or My jobs → the job, when it is sent back.

**In this picture.** Round 1: Ada sent Hook B back with her note; Hook A and Hook C wait for her decision. Hook B is open. Nothing is uploaded yet: "Resubmit · 0/1 fixed" is shut.

**The usual order.** Read the note and the comments; upload the new version under the player; press Resubmit when every ad sent back has one.

## Picture a: The round: the ads, the player and the reviewer's note

![A round of changes, picture a](14a-editor-revision-round.png)

1. **Revisions**: The path to this page; "Revisions" goes back to the list. Next: Revisions opens (08-13).
2. **Resubmit**: Sends the job back to the agency, with the new versions. Shut until every ad sent back has a new version; the line under it says how many are done. Next: The page says "Resubmitted. The agency reviews the new versions."; the agency's admins and managers are told in the app (bell).
3. **Job brief and files**: The job's page: the script, the clips, the brand kit and the questions. Next: The job's page opens (08-08).
4. **A version**: The versions of the ad; "Sent back" marks the one the comments are on. Next: The player shows that version.
5. **An ad**: The job's ads with their state; the open one is marked. Approved ones are locked. Next: That ad opens in the player.
6. **The timeline**: Drag to a moment. The marks on it are comments. Next: The picture moves to that moment.
7. **Play**: Plays or pauses the ad. Next: Pausing is where a comment is pinned.
8. **One frame back**: Steps back one frame, to find the exact moment. Next: The picture moves one frame back.
9. **One frame on**: Steps forward one frame. Next: The picture moves one frame on.
10. **Speed (1.0x)**: The playing speed; each press moves to the next speed. Next: The ad plays at that speed.
11. **Full screen**: Shows the ad over the whole screen. Next: The player fills the screen; Escape comes back.

## Picture b: Under the player: the ad sent back, and the upload of its next version

![A round of changes, picture b](14b-editor-revision-round.png)

12. **The ad's picture**: The current version of the ad sent back, small, with its length. Next: The player above shows it.
13. **Upload V2**: Uploads the next version of this ad, the one with the changes. Next: The computer's file window opens; the upload runs with a bar and Cancel. Then the ad reads "New version uploaded" and Resubmit counts it.
14. **Play (a version)**: Plays that version in the player above. Next: The player shows that version.
15. **Download (a version)**: Downloads that version. Next: The browser saves the file.

## Also on this screen

- **The other ads**: Each opens that ad on this page, as Hook B does.

## Not shown in these pictures

- Comments: when the agency (or later the client, 09-14) pinned comments to the picture, they are listed beside the player, each with a tick for "done" and Reply.
- Resubmitted: "Resubmitted. The agency reviews the new versions." and the page is read only.

Read from: apps/main/src/modules/editing/pages/EditorRevisionPage.vue, editing/components/AdCard.vue, packages/client-view/src/player/ReviewPlayer.vue, CommentList.vue, EarlierComments.vue, core/i18n/locales/en/app.json (app.editing.revisions), EditorRevisionPage.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
