# The questionnaire: a question's comments

Reader: the client · computer width (1600)

**Who uses it.** Every client person of the brand, and the agency on its answers page (01-11). A client person may edit or delete their own comment, and resolve only a thread they started; the agency may resolve any.

**What it is for.** A conversation about one question: the agency asks what an answer means, the client explains. The comments sit with the question, so the answer and the talk stay together.

**How to get there.** The comment icon under a question (01-07); the number on it is how many threads are open.

**In this picture.** Ada Admin of the agency asked whether the 14 euro is for a first order or for a new subscription; Vera replied in the same thread. The rest of the page is as in 01-07; the page title above it is left out of the picture.

**The usual order.** Read the thread and press Reply to answer in it; to ask something new about the question, write in the box below and press Send.

![The questionnaire: a question's comments](08-client-questionnaire-comment.png)

Above the dashed line: the page's title row, to show where this is (the page goes on between the two; its controls are under "Also on this screen").

## The numbers

1. **The answer**: The answer the comments are about; it can be changed here while reading them. Next: Saved as you type (01-07).
2. **Comments on this question**: Opens or closes the comments. Next: The comments close; the number of open threads stays on the icon.
3. **Edit**: Changes your own comment, while nobody has replied after it. Next: The comment becomes a box with Save and Cancel. Who: The writer of the comment only.
4. **Delete**: Deletes your own comment, after a question "Delete this comment?". The thread keeps a line "This comment was deleted." Next: "Yes, delete" and Cancel appear beside it. Who: The writer of the comment only.
5. **Reply**: Answers in this thread. Next: A box "Write a reply…" opens under the thread, with Send and Cancel.
6. **Write a comment**: A new thread on this question, for something the threads above do not cover. Next: Send becomes pressable once something is typed.
7. **Send**: Saves the new comment as a thread of its own. Next: It appears above, with your name; the agency is told (in the app, and by e-mail at most every 30 minutes).

## Also on this screen

- **The list of sections and Open Team**: As in 01-07.
- **The other answers of the section**: As in 01-07: each is saved as it is given.
- **The comment icons of the other questions**: Each opens the comments of its own question, as here.
- **Back and Next**: As in 01-07: the section before, or the next one.

## Not shown in this picture

- Resolve: on a thread you started, Resolve closes it; it moves under "Resolved {count}", where Reopen brings it back.
- Removed by the agency: an agency admin may remove the text of a client comment; it then reads "Removed by the agency."
- Too many comments in a short time: "Too many comments in a short time. Wait a moment."

Opened in the run, to check that they still open, and closed again: 4 (of these, 4 only to the confirm box, then cancelled).

Read from: apps/portal/src/questionnaire/QuestionComments.vue, questionnaire/comments.ts, packages/client-view/src/components/QuestionThread.vue, CommentThread.vue, packages/client-view/src/locales/en.json, apps/api/app/Modules/Portal/Questionnaire/Services/QuestionnaireComments.php, QuestionnaireNotifier.php. The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
