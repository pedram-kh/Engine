# A comment and its answer

Reader: the client · computer width (1600)

**Who uses it.** Every client person of the brand writes, replies and deletes their own comments; the person who started a thread resolves it (as does the agency). The agency's team reads and answers the same comments on the strategy page (04-11).

**What it is for.** Under every section and every concept, the client and the agency talk it over in threads. Each comment shows who wrote it; an answer from the agency carries the agency's name.

**How to get there.** Any section of the wave (04-06) → Comments, under the answer.

**In this picture.** Vera asked: "Can "Full until lunch" be said safely? Some of our customers have lunch at two." Ada answered under it: "Yes: the videos only show eleven o'clock, as the explainer says. We never name a later hour." Vera's own comment shows as "You"; Ada's answer shows as "Ada" with the agency's name, Catalyst. The thread is open.

**The usual order.** Write in the box at the bottom and Send; answer a thread with Reply; once settled, Resolve it.

![A comment and its answer](10-client-wave-comment.png)

Above the dashed line: the page's title row, to show where this is (the page goes on between the two; its controls are under "Also on this screen").

## The numbers

1. **Comments**: Closes the comments again; the counts stay on the button. Next: Only the button is left.
2. **Section**: The part the comments are on (here the whole section; on a concept also each picture). Pressing it shows that part on the page. Next: The page scrolls to that part.
3. **Delete**: Deletes your own comment, after a question on the same line: "Delete this comment?" with Yes, delete and Cancel. With answers under it, it reads "This comment was deleted." and the answers stay. Next: The comment is gone, or marked deleted.
4. **Reply**: Answers in this thread: a box "Write a reply…" opens under it, with Cancel and Send. Next: The reply is listed under the last one; the agency is told.
5. **Resolve**: Marks the thread settled. Offered to the person who started it (and to the agency). Next: The thread moves under "Resolved 1", folded; Reopen brings it back.
6. **New comment**: A new comment on the section, at most 4000 characters ("0 / 4000" counts them). Next: Send can be pressed once something is typed.
7. **Send**: Posts the comment as a new thread. Shut while the box is empty. Next: The thread is listed with "You" and the date; the agency is told.

## Also on this screen

- **Strategy & scripts (the first word of the path)**: Back to Home (04-05).
- **The six parts of the wave**: Each opens that part of the wave on this page, as on 04-06.
- **SK Slovakia**: The market whose parts are shown, as on 04-06.
- **Request changes and Approve section**: The answer to the section, as on 04-06.

## Not shown in this picture

- Your own comment with no answer yet: Edit beside Delete; once edited it reads "edited".
- A comment whose text the agency removed: "Removed by the agency."
- Something new since your last visit: "New" on the comment and on the Comments button. The client gets no e-mail about an answer.
- Too many in a short time: "Too many comments in a short time. Wait a moment."

Opened in the run, to check that they still open, and closed again: 3 (of these, 3 only to the confirm box, then cancelled).

Read from: packages/client-view/src/components/CommentsBox.vue, CommentThread.vue, packages/client-view/src/locales/en.json (comments), apps/api/app/Modules/Strategy/Services/ClientCommentView.php, Strategy/Services/ClientCommentService.php, apps/api/app/Modules/Portal/Http/Controllers/PortalCommentController.php. The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
