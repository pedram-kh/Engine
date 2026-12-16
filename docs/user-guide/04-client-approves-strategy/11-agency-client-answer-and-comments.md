# The client's answer on the strategy page

Reader: the agency · computer width (1600)

**Who uses it.** Every member of the agency's team who may open the strategy reads, comments and replies. Record on the client's behalf: an admin or a manager. Remove text: an admin only.

**What it is for.** Above the USPs, the personas and the matrix, a strip shows the client's answer to that section, its history, and the comments the client and the agency write on it; the agency's comments are visible to the client. (On the concepts, each card has the same.)

**How to get there.** Strategy & Scripts → USPs, Personas or Messaging matrix: the strip "Client's answer to this section" at the top.

**In this picture.** Slovakia's matrix: Vera Client asked for changes ("Changes requested", the date and her name), with her reason under it; the history (open) lists that one answer. Her reason is also the first comment of the thread, which Ada has not answered yet.

**The usual order.** Read the answer and its reason; answer in the thread with Reply; change the matrix (03-08); Resolve the thread once the change is made.

![The client's answer on the strategy page](11-agency-client-answer-and-comments.png)

Above the dashed line: the page's title row, to show where this is (the page goes on between the two; its controls are under "Also on this screen").

## The numbers

1. **Record on the client's behalf**: Writes down the client's answer when it came by phone or in a meeting. Next: A box opens (04-12). Who: An admin or a manager.
2. **Hide history**: Shows or hides every answer given to this section, newest first: approvals, requests for changes, undos, and those recorded by the agency, with who and when. Next: The list folds away; the button reads "Show history".
3. **Comments**: The comments on this section, the same the client sees in the portal (04-10). "Visible to the client" says so. Next: The comments fold away.
4. **Section**: The part the comments are on; pressing it shows that part on the page. Next: The page scrolls to it.
5. **Remove text**: Takes the words of a client's comment away, after a question on the same line ("Remove the text of this comment? The comment stays, marked as removed."), for words that should not stay. The client then sees "Removed by the agency.". Next: The comment stays, marked as removed. Who: An admin only.
6. **Reply**: Answers the client in this thread: "Write a reply…", with Cancel and Send. Next: The reply is listed under your name; in the portal it shows with the agency's name (04-10). The client gets no e-mail: "New" shows on their next visit.
7. **Resolve**: Marks the thread settled, for the client too. Next: The thread moves under "Resolved 1"; Reopen brings it back.
8. **New comment**: A new comment on the section, visible to the client, at most 4000 characters. Next: Send can be pressed once something is typed.
9. **Send**: Posts the comment as a new thread. Shut while the box is empty. Next: The thread is listed with your name; the client sees it in the portal.

## Also on this screen

- **Back to wave (the arrow)**: Back to the wave page (02-06).
- **Preview as client**: The wave as the client sees it (04-04).
- **Share with client**: The sheet of what is shared (04-01).

## Not shown in this picture

- No answer yet: "No answer from the client yet".
- Recorded by the agency: "Recorded on the client's behalf by" and the name, with "said by …" and the reason.
- Changed after an approval: "Approved · changed since approval" beside the title.
- A staff member: no "Record on the client's behalf"; a manager: no "Remove text".

Opened in the run, to check that they still open, and closed again: 5 (of these, 5 only to the confirm box, then cancelled).

Read from: apps/main/src/modules/strategy/components/SectionClientStrip.vue, strategy/client/ClientStanding.vue, standing.ts, agencyComments.ts, packages/client-view/src/components/CommentsBox.vue, CommentThread.vue, core/i18n/locales/en/app.json (app.strategy.standing, app.strategy.behalf), apps/api/app/Modules/Strategy/Http/Controllers/ClientCommentController.php, Strategy/Services/ClientCommentView.php (can_remove_text), Strategy/Services/ClientActivityNotifier.php. The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
