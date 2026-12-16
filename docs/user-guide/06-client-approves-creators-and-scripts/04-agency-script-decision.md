# Recording a script's decision for the client

Reader: the agency · computer width (1600)

**Who uses it.** An admin or a manager of the agency. A staff member does not see "Record on the client's behalf"; an editor cannot open the strategy.

**What it is for.** When the client answers a script outside the portal, the agency records the answer here, on the newest version sent. It counts: the script becomes Approved or Changes requested, as if the client had pressed the button in the portal (06-02), and the answer shows above the brief.

**How to get there.** Strategy & Scripts → step "Scripts" → the script → "Record on the client's behalf" in the bar above the brief (there once a version has been sent).

**In this picture.** Opened on Mira Novak's Script 1, whose version 1 went to Oatvane and waits for an answer (the list on the left reads "Client review · v1"). The box is for that version: "Client decision on version 1". "Approved" is chosen, as the box opens; nothing is typed and nothing is saved.

**The usual order.** Choose what the client said, write why you are recording it, add who at the client said it; Save.

![Recording a script's decision for the client](04-agency-script-decision.png)

## The numbers

1. **Approved**: The client approved this version. Next: Chosen (as here); the last field is "Note (optional)".
2. **Changes requested**: The client asked for changes. Next: The last field becomes "Comment": what should change, which is needed.
3. **Why you are recording this**: Why the agency records the answer, at most 500 characters; needed. Next: Shown with the answer above the brief ("Reason: …") and kept on the version.
4. **Who at the client said it (optional)**: The name of the person at the client who gave the answer, if known. Next: Shown with the answer: "said by …".
5. **Note (optional)**: A note on the approval. Next: It becomes the first comment on the script, which the client reads in the portal (06-02).
6. **Cancel**: Closes the box; nothing is saved. A click outside the box does not close it. Next: The script, as before.
7. **Save**: Records the answer on version 1. "A later decision replaces this one as the current one. Earlier decisions stay listed on their version." Next: The bar moves to Approved (or Changes requested), and the answer shows under it as a banner: green "Client approved v1" (or amber "Client requested changes on v1", with the comment in full), then "Recorded on the client's behalf by Ada Admin" with the time, and "Reason: …". In the portal the client sees "Approved · recorded by Ada Admin (Catalyst) on your behalf". Nobody is told.

## Not shown in this picture

- The banner above the brief: it shows only once the script has an answer, and in this example nobody has answered yet (Vera answers in the portal, 06-02; stage 07 starts from her approval). When the client answered in the portal, its second line is her name and the time ("Vera Client · …"). Once the script is edited after an approval: "The script was edited after this: v1 is what the client approved."
- Save with what is needed missing: the field reads "This field is required."
- A newer version sent meanwhile: "A newer version was sent. Reload and look at the newest one."
- After the brief is sent to the creator (stage 07), Save is refused: "Locked since the brief was sent."
- Before a version is sent, the bar has no "Record on the client's behalf" (05-06).

Read from: apps/main/src/modules/strategy/components/ScriptDecisionDialog.vue, ScriptStatusBar.vue (canRecord), ScriptDecisionBanner.vue, ScriptEditor.vue, strategy/client/standing.ts (whoLabel), core/i18n/locales/en/app.json (app.strategy.scripts.review, app.strategy.behalf, app.strategy.standing), apps/api/app/Modules/Strategy/Services/ScriptDecisionService.php, ClientAnswerService.php (script, attachReason), ScriptReview.spec.ts (test names: the decision, the banner). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
