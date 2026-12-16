# Recording a creator's decision for the client

Reader: the agency · computer width (1600)

**Who uses it.** An admin or a manager of the agency. A staff member does not see "Record on the client's behalf"; an editor cannot open the strategy.

**What it is for.** When the client says yes or no to a creator outside the portal (by phone, in a meeting, by e-mail), the agency records it here. It counts as the client's answer: the portal shows it as recorded by the agency on the client's behalf, and the creator's card on the campaign's board moves as if the client had pressed the button (06-01).

**How to get there.** Strategy & Scripts → step "Creators" → "Record on the client's behalf" on the creator's card.

**In this picture.** Opened for Mira Novak ("SK-C1 · Mira Novak"), whom Oatvane has not answered yet. "Approved" is chosen, as the box opens; nothing is typed and nothing is saved. Under the fields, in red, what is still missing before Save: "Write why you are recording this answer."; it goes once a reason is written.

**The usual order.** Choose what the client said, write why you are recording it (for example "Approved by phone on 3 May"), add who at the client said it; Save.

![Recording a creator's decision for the client](03-agency-creator-decision.png)

## The numbers

1. **Approved**: The client approved the creator. Next: Chosen (as here); the last field is "Note (optional)".
2. **Suggest another**: The client wants another creator in this place. Next: The last field becomes "Comment": what the client said, which is needed.
3. **Why you are recording this**: Why the agency records the answer, at most 500 characters; needed. Next: Kept with the answer, in the history ("Reason: …").
4. **Who at the client said it (optional)**: The name of the person at the client who gave the answer, if known. Next: Shown with the answer: "said by …".
5. **Note (optional)**: A note on the approval. Next: It becomes the first comment on the creator, which the client reads in the portal (06-01).
6. **Cancel**: Closes the box; nothing is saved. A click outside the box does not close it. Next: The creators step, as before.
7. **Save**: Records the answer. "A new decision becomes the current one. Earlier decisions stay in the history." Next: The card reads "Approved" with the date and "Recorded on the client's behalf by Ada Admin", then "Reason: …"; "History (1)" appears under it. Approved, with the creator's acceptance: her card on the campaign's board moves to Selected ("The creator's card moved to Selected on the board."). In the portal the client sees "Approved · recorded by Ada Admin (Catalyst) on your behalf". Nobody is told: the agency wrote it itself.

## Not shown in this picture

- Suggest another with nothing written: the red line reads "Write why you are recording this answer and what the client asked to change."
- Save with what is needed missing: the field reads "This field is required."
- A card that cannot move on the board: "The card was not moved: it is not in the right place on the board yet."
- After the brief is sent to the creator (stage 07), Save is refused: "Locked since the brief was sent."

Read from: apps/main/src/modules/strategy/components/CreatorDecisionDialog.vue, strategy/components/WaveCreatorCard.vue (creator-decide, the client's answer on the card), CreatorsStep.vue (openDecision, the notices), strategy/composables/useStrategyContext.ts (canDecide), core/i18n/locales/en/app.json (app.strategy.creators.decision, app.strategy.behalf, app.strategy.handoff.errors), apps/api/app/Modules/Strategy/Services/WaveCreatorDecisionService.php, ClientAnswerService.php (creator, attachReason), WaveCreatorBoardRules.php, CreatorsStep.spec.ts (test names). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
