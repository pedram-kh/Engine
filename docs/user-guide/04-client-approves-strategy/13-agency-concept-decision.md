# Recording a concept's decision for the client

Reader: the agency · computer width (1600)

**Who uses it.** An admin or a manager of the agency.

**What it is for.** When the client decides on a concept outside the portal, the agency records the decision here. Unlike a section's answer, it counts: the concept becomes Approved or Changes requested, as if the client had pressed the button, and the step is complete once every concept is approved.

**How to get there.** Concepts (03-11) → the menu of a concept (…) → "Record on the client's behalf"; or the same button in the line above the concepts ("1 of 2 approved · 1 awaiting client · 0 changes requested"), which first asks which concept.

**In this picture.** Opened for concept 2, "The machine in the corridor", which waits for the client ("2 · The machine in the corridor"). "Approved" is chosen, as the box opens; nothing is saved. Under the fields, in red, what is still missing before Save: "Write why you are recording this answer."; it goes once a reason is written.

**The usual order.** Choose the decision, write why you are recording it, and the client's name; Save.

![Recording a concept's decision for the client](13-agency-concept-decision.png)

## The numbers

1. **Approved**: The client approved the concept. Next: Chosen (as here); the last field is "Note (optional)".
2. **Changes requested**: The client asked for changes. Next: The last field becomes "What should change", which is needed.
3. **Why you are recording this**: Why the agency records the decision, at most 500 characters; needed. Kept in the record. Next: Shown with the decision in the history.
4. **Who at the client said it (optional)**: The name of the person at the client. Next: Shown with the decision.
5. **Note (optional)**: A note on the approval. Next: Shown on the card with the decision.
6. **Cancel**: Closes the box; nothing is saved. A click outside the box does not close it. Next: The concepts, as before.
7. **Save**: Records the decision. "A new decision replaces the status. Earlier decisions stay in the record." Next: Concept 2 reads "Approved"; the line above reads "2 of 2 approved"; in the portal the client sees it recorded on their behalf, and Home has no wave task left.

## Not shown in this picture

- Changes requested with nothing written: the red line reads "Write why you are recording this answer and what the client asked to change."
- Save with what is needed missing: the field reads "This field is required."
- From the line above the concepts: a list "Concept" first, to choose which one.

Read from: apps/main/src/modules/strategy/components/ConceptDecisionDialog.vue, strategy/components/ConceptsStep.vue (banner, menu), strategy/components/ConceptCard.vue (concept-menu-decide, concept-client), core/i18n/locales/en/app.json (app.strategy.concepts.decision, app.strategy.client), apps/api/app/Modules/Strategy/Services/ClientAnswerService.php (concept). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
