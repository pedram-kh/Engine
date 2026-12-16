# AI drafts of concepts

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member asks the AI and accepts or throws away its drafts. Only an admin or a manager sees how much of the month's AI budget is used. An editor never sees the strategy.

**What it is for.** The AI writes three to six concepts for the market, each for one persona and built on its USPs. An accepted draft becomes a concept card marked "From an AI draft".

**How to get there.** Concepts (03-11) → AI draft → Ask.

**In this picture.** Three concept drafts for Slovakia wait, one for each persona, under the two concepts Ada wrote.

**The usual order.** Read each; Edit; Accept the ones worth keeping. A market holds at most 30 concepts.

![AI drafts of concepts](07-agency-ai-concepts.png)

Above the dashed line: the page's title row, to show where this is (the page goes on between the two; its controls are under "Also on this screen").

## The numbers

1. **Choose all**: Ticks every draft of the box (each card also has its own tick box). Next: The bar says how many are chosen, and the two buttons beside it can be used.
2. **Throw away chosen**: Throws away the chosen drafts, after a question: "Throw away the chosen drafts?" They cannot be brought back. Next: Shut until a draft is chosen. Then a box asks first.
3. **Accept chosen**: Accepts all the chosen drafts together, or none of them if one cannot be accepted (too long, or with an internal code). Next: Shut until a draft is chosen. Then the drafts become real items of the page.
4. **Throw away**: Throws the draft away, at once and for good. Next: The card goes. Nothing else changes.
5. **Edit**: Opens the draft to change its words before it is accepted, with Cancel and Save. Save keeps the change in the draft; nobody else sees it yet. Next: The draft shows "Edited".
6. **Accept**: Makes the draft a concept card of this market, as if someone of the team had written it. Its texts carry the mark "From an AI draft" (10-11) until somebody changes them. Next: The card leaves the box and the concept is added to the market's concepts, marked "From an AI draft".

## Also on this screen

- **The tick box of each draft**: Chooses it, to decide several together.
- **The second draft**: The same Throw away, Edit and Accept.
- **Back to wave**: Back to the wave page (02-06).
- **Preview as client**: The wave as Oatvane's people see it in the portal (04-04).
- **Share with client**: The sheet that says which parts of the wave the client can see (04-01).
- **The steps (USPs to Scripts)**: Each opens that step of the strategy (03-01).

## Not shown in this picture

- The third draft, "The biscuit drawer stays shut" for SK3 "The desk starter", is left out of this picture: it has the same parts and buttons.
- The market full (30 concepts): "This market has the most concepts it can have. Archive one before you ask for drafts."
- No persona or no USP yet: "There is nothing to write concepts from yet."

Read from: apps/main/src/modules/strategy/components/ConceptsStep.vue, strategy/components/AiConceptCard.vue, strategy/components/AiCardShell.vue, strategy/components/ConceptCard.vue, apps/api/app/Modules/Ai/Drafting/ConceptDrafts.php. The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
