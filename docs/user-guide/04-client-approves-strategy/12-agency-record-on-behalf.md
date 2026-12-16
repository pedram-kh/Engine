# Recording a section's answer for the client

Reader: the agency · computer width (1600)

**Who uses it.** An admin or a manager of the agency.

**What it is for.** When the client answers by phone, in a meeting or by e-mail, the agency writes the answer down here, with why it is recording it and, if wished, who at the client said it. It shows to the client as recorded by the agency on their behalf. A section's answer is for information only: it locks and completes nothing.

**How to get there.** USPs, Personas or Messaging matrix (04-11) → "Record on the client's behalf" in the strip.

**In this picture.** Opened on the USPs, which the client has not answered yet. "Approved" is chosen, as the box opens; nothing is typed and nothing is saved.

**The usual order.** Choose what the client said, write the reason (for example "Approved by phone on 3 May"), add the name if known, Save.

![Recording a section's answer for the client](12-agency-record-on-behalf.png)

## The numbers

1. **Approved**: The client approved the section. Next: Chosen (as here).
2. **Changes requested**: The client asked for changes. Next: A field "Comment" appears for what the client asked to change; it is needed.
3. **Why you are recording this**: Why the agency records the answer, at most 500 characters; needed. Next: Kept with the answer, in the history. Without it, Save does not go ahead.
4. **Who at the client said it (optional)**: The name of the person at the client, if known. Next: Shown in the history: "said by …".
5. **Cancel**: Closes the box; nothing is saved. A click outside the box does not close it. Next: The strategy page, as before.
6. **Save**: Records the answer. Nobody is told: the agency wrote it itself. Next: The strip shows the answer as recorded on the client's behalf by you, with the reason; the client sees it as recorded by the agency on their behalf.

## Not shown in this picture

- Save without the reason: the field reads "This field is required." (as does "Comment", left empty when changes are asked for).
- Changes requested: the field "Comment" (at most 4000 characters), which becomes a comment in the section's thread.

Read from: apps/main/src/modules/strategy/components/SectionBehalfDialog.vue, core/i18n/locales/en/app.json (app.strategy.behalf), apps/api/app/Modules/Strategy/Services/ClientAnswerService.php (section), strategy/pages/StrategyPage.vue (canDecide). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
