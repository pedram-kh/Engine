# Reviewing the ads

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member reviews and decides. An editor never sees this page.

**What it is for.** Every ad of the job, one at a time, in a player: comments pinned to a moment (with a drawing on the picture if needed), and the decision on each ad: Approve, or Ask for changes. When every ad is approved, the job is approved and the ads are ready for the client.

**How to get there.** The wave's page → Editing → Review ads on the job's row (08-04); or the editor's bell "Ads sent for review".

**In this picture.** Edna sent the three ads (V1 of each). Nobody has looked yet: "Ads approved: 0 of 3", no comment. The first ad, Hook A, is open.

**The usual order.** Play each ad; pause and comment where something should change; Approve it, or Ask for changes (08-12); go to the next ad above the player.

![Reviewing the ads](11-agency-review-player.png)

## The numbers

1. **Back (the arrow)**: Back to the wave's Editing tab. Next: The Editing tab opens (08-04).
2. **An ad**: The job's ads, each with its state; the open one is marked. Next: That ad opens in the player.
3. **A version**: The ad's versions (V1, V2…); the current one is marked. An older one can be watched with its comments. Next: The player shows that version.
4. **Approve**: Approves this ad at once (there is no confirm box). An approved ad is locked: no new version. Next: The ad reads Approved; when it is the last one, the job is approved and the editor and the agency's admins and managers are told in the app (bell).
5. **Ask for changes**: Sends this ad back to the editor, with a note. Next: A box opens for the note (08-12).
6. **Comments**: The comments on this ad, with their times. Next: The panel below shows the comments.
7. **Script**: The hook and the lines of this ad, in both languages. Next: The panel below shows the script.
8. **Details**: The ad's file, format, length and size, the creator, the market, the versions and the decisions so far. Next: The panel below shows the details.
9. **A comment**: A comment at the paused moment. Next: Kept when Comment is pressed.
10. **Draw**: Draw on the picture to show what you mean (on a computer; not on a phone). Next: Drawing tools appear over the video; the drawing goes with the comment.
11. **Comment**: Saves the comment at that moment, with its drawing. Next: It appears in the list with its time; the editor sees it on the round (08-14) when the ad is sent back.
12. **The timeline**: Drag to a moment. The marks on it are comments. Next: The picture moves to that moment.
13. **Play**: Plays or pauses the ad. Next: Pausing is where a comment is pinned.
14. **One frame back**: Steps back one frame, to find the exact moment. Next: The picture moves one frame back.
15. **One frame on**: Steps forward one frame. Next: The picture moves one frame on.
16. **Speed (1.0x)**: The playing speed; each press moves to the next speed. Next: The ad plays at that speed.
17. **Full screen**: Shows the ad over the whole screen. Next: The player fills the screen; Escape comes back.

## Also on this screen

- **The other ads**: Each opens that ad in the player, as the first one does.
- **All, Open and Done (above the comments)**: Show all the comments, the open ones, or the ones the editor ticked as done; each with its count.

## Not shown in this picture

- Approved: the decision part reads "V1 approved by … on …. The ad is locked."
- Ready for the client: when every ad is approved, a line says so, with a way to the deliverables (08-16).
- An older version: a line says which version is current, with "Show V…".

Read from: apps/main/src/modules/editing/pages/AgencyReviewPage.vue, editing/review/DecisionPanel.vue, ReviewScriptTab.vue, ReviewDetailsTab.vue, packages/client-view/src/player/ReviewPlayer.vue, CommentComposer.vue, CommentList.vue, EarlierComments.vue, core/i18n/locales/en/app.json (app.editing.review), AgencyReviewPage.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
