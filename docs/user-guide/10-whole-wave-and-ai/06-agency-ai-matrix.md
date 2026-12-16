# AI drafts in the matrix

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member asks the AI and accepts or throws away its drafts. Only an admin or a manager sees how much of the month's AI budget is used. An editor never sees the strategy.

**What it is for.** The AI writes only into empty cells of the matrix: a level and a message for each persona. The drafts stand in a table of their own above the real matrix; a filled cell is never touched.

**How to get there.** Messaging matrix (03-08) → AI draft → Ask.

**In this picture.** The new USP "The cup goes in the paper bin" had no cells in Slovakia, so the AI drafted its three: one per persona. The matrix of Slovakia is shared with Oatvane, so the box warns that accepting shows a cell to the client at once.

**The usual order.** Read the row; Edit a cell where the level or the words are not right; Accept, or Choose all and Accept chosen.

![AI drafts in the matrix](06-agency-ai-matrix.png)

Above the dashed line: the page's title row, to show where this is (the page goes on between the two; its controls are under "Also on this screen").

## The numbers

1. **Choose all**: Ticks every draft of the box (each card also has its own tick box). Next: The bar says how many are chosen, and the two buttons beside it can be used.
2. **Throw away chosen**: Throws away the chosen drafts, after a question: "Throw away the chosen drafts?" They cannot be brought back. Next: Shut until a draft is chosen. Then a box asks first.
3. **Accept chosen**: Accepts all the chosen drafts together, or none of them if one cannot be accepted (too long, or with an internal code). Next: Shut until a draft is chosen. Then the drafts become real items of the page.
4. **Choose this draft**: Ticks this cell, to decide several together. Next: The bar counts it.
5. **Throw away**: Throws the draft away, at once and for good. Next: The card goes. Nothing else changes.
6. **Edit**: Opens the draft to change its words before it is accepted, with Cancel and Save. Save keeps the change in the draft; nobody else sees it yet. Next: The draft shows "Edited".
7. **Accept**: Makes the draft the cell of the matrix, as if someone of the team had written it. Next: The cell is filled in the matrix below; a Priority or Support cell also becomes an angle of the persona. The matrix is shared, so Oatvane sees it at once.

## Also on this screen

- **The other two cells**: The same tick box, Throw away, Edit and Accept.
- **Back to wave**: Back to the wave page (02-06).
- **Preview as client**: The wave as Oatvane's people see it in the portal (04-04).
- **Share with client**: The sheet that says which parts of the wave the client can see (04-01).
- **The steps (USPs to Scripts)**: Each opens that step of the strategy (03-01).

## Not shown in this picture

- A market with nothing filled yet: the box offers "Let AI draft this matrix", with the USPs and personas it is ready to use.
- Every cell filled: asking is refused: "Nothing is empty here, so there is no place for a draft."
- Somebody filled a cell meanwhile: "Somebody filled this cell in the meantime. Nothing was changed."

Read from: apps/main/src/modules/strategy/components/MatrixStep.vue, strategy/components/AiDraftBox.vue, strategy/components/AiDraftMatrix.vue, strategy/components/AiDraftCard.vue, apps/api/app/Modules/Ai/Drafting/MatrixDrafts.php. The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
