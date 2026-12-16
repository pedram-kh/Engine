# The client's ad player

Reader: the client · computer width (1600)

**Who uses it.** The brand's client people (here Vera, of Oatvane), signed in to the client portal. Every control is for any of them. The agency sees the same ad and the client's marks from its batch page (09-12).

**What it is for.** The client watches one ad, decides it (Approve or Request changes) and leaves comments pinned to a moment, with a drawing on the picture if needed. Nothing reaches the agency until the client presses Submit for the whole batch.

**How to get there.** Client portal → Ads → the batch → the creator → the ad. Vera is told by e-mail that ads are ready for review.

**In this picture.** Vera has asked for changes on the first ad, with a note, and left a comment at 0:02 with a red box drawn on the picture. She approved the second ad. She has not submitted yet.

**The usual order.** Play the ad; pause where something should change and write a comment there (with a drawing if it helps); decide the ad (Approve, or Request changes with a note); go to the next ad in the strip; when every ad is decided, press Submit.

![The client's ad player](09-client-ad-player.png)

## The numbers

1. **Mira Novak**: Back to the creator's ads in this batch. Next: The creator's folder opens (09-08).
2. **Hook A Changes requested**: The creator's ads across the top, each with its decision so far. Pressing one opens it. Next: That ad opens on this page.
3. **Approve**: Marks this ad approved. Next: Saved as a draft for Vera's team; the agency sees it only after Submit.
4. **Request changes**: Marks this ad for changes. A note or at least one comment is needed. Next: The note box opens; the counts at the bottom change.
5. **Change the note**: Opens the note of "Request changes" again, to change it. Next: The note becomes a box with Save.
6. **Clear my decision**: Takes the decision back, so the ad is undecided again. Comments stay. Next: Both buttons are offered again; the counts at the bottom change.
7. **Comments**: The comments on this ad, with their times. Next: The panel below shows the comments.
8. **Script**: Shows the hook and the lines of this ad, in both languages. Next: The panel below shows the script.
9. **Details**: Shows the ad's label, creator, market, version, length and when it was sent. Next: The panel below shows the details.
10. **0:02.0**: The moment the comment is pinned to. Pressing it moves the player there and shows the drawing. Next: The player stops at that moment.
11. **Reply**: Answers the comment, in the same thread. Next: A reply box opens under the comment.
12. **Edit**: Changes your own comment, until Submit. Next: The comment becomes a box with Save. Who: The writer of the comment only.
13. **Delete**: Deletes your own comment at once (there is no confirm box), until Submit. Next: The comment leaves the list. Who: The writer of the comment only.
14. **Your comment**: A comment at the paused moment. Next: It is kept as "Not sent yet" until Submit.
15. **Draw**: Draw on the picture to show what you mean (on a computer; not on a phone). Next: Drawing tools appear over the video; the drawing goes with the comment.
16. **Comment**: Saves the comment at that moment, with its drawing. Next: It appears in the list above as "Not sent yet"; Reply, Edit and Delete stay open until Submit.
17. **Position in the video**: The timeline: drag to a moment. The marks on it are comments. Next: The picture moves to that moment.
18. **Play**: Plays or pauses the ad. Next: Pausing is where a comment is pinned.
19. **Back a little**: Steps back one frame, to find the exact moment. Next: The picture moves one frame back.
20. **Forward a little**: Steps forward one frame. Next: The picture moves one frame on.
21. **Speed (1.0x)**: The playing speed; each press moves to the next speed. Next: The ad plays at that speed.
22. **Full screen**: Shows the ad over the whole screen. Next: The player fills the screen; Escape comes back.
23. **Submit feedback to Catalyst**: Sends all decisions and comments of the batch to the agency at once. Shut until every ad is decided. Next: A box confirms (09-10); then the agency is told and the page thanks Vera (09-11). Here it is still shut: Hook C is not decided yet.

## Also on this screen

- **The other ads in the strip**: Each opens that ad on this page, as the first one does.
- **The marks on the timeline**: One mark for each comment, with its writer's initials. Pressing a mark moves the player to that comment's moment.

## Not shown in this picture

- Submitted: after Submit the panel shows the decision sent, comments are closed and nothing can be decided.
- An older version: when a newer version was sent, a line links to it.
- Phone width: drawing is not offered; a line says why.
- Refusal: Request changes with no note and no comment is refused in the panel.
- Cannot play: where the browser cannot play the file, Download is offered if the agency allowed downloads.

Read from: apps/portal/src/pages/AdItemPage.vue, ads/DecisionPanel.vue, AdConversation.vue, AdsFooter.vue, SubmitDialog.vue, packages/client-view/src/player/ReviewPlayer.vue, CommentComposer.vue, DrawingTools.vue, apps/portal/tests/unit/pl8.ads.spec.ts (test names, part j). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
