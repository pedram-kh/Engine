# AI drafts of USPs

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member asks the AI and accepts or throws away its drafts. Only an admin or a manager sees how much of the month's AI budget is used. An editor never sees the strategy.

**What it is for.** The AI's drafts wait in a box of their own under the cards. Nobody sees them until someone of the team accepts one: then it becomes an ordinary USP card.

**How to get there.** USPs (03-01) → AI draft → Ask (10-03). "AI drafts waiting below" above the cards leads here.

**In this picture.** The AI wrote three drafts; Ada accepted the first, which is now the fourth USP card, "The cup goes in the paper bin". Two drafts wait. The USPs are shared with Oatvane, so the box warns that accepting shows a USP to the client at once.

**The usual order.** Read each draft; Edit it where the words are not right; Accept the good ones and throw away the rest.

![AI drafts of USPs](05-agency-ai-usps.png)

Above the dashed line: the page's title row, to show where this is (the page goes on between the two; its controls are under "Also on this screen").

## The numbers

1. **Choose all**: Ticks every draft of the box (each card also has its own tick box). Next: The bar says how many are chosen, and the two buttons beside it can be used.
2. **Throw away chosen**: Throws away the chosen drafts, after a question: "Throw away the chosen drafts?" They cannot be brought back. Next: Shut until a draft is chosen. Then a box asks first.
3. **Accept chosen**: Accepts all the chosen drafts together, or none of them if one cannot be accepted (too long, or with an internal code). Next: Shut until a draft is chosen. Then the drafts become real items of the page.
4. **Choose this draft**: Ticks this draft, to decide several together with the bar above. Next: The bar counts it.
5. **Throw away**: Throws the draft away, at once and for good. Next: The card goes. Nothing else changes.
6. **Edit**: Opens the draft to change its words before it is accepted, with Cancel and Save. Save keeps the change in the draft; nobody else sees it yet. Next: The draft shows "Edited".
7. **Accept**: Makes the draft a USP card, as if someone of the team had written it. Next: The card leaves the box and the USP is the last card of the row. The USPs are shared, so Oatvane sees it at once.

## Also on this screen

- **The second draft**: The same tick box, Throw away, Edit and Accept.
- **Back to wave**: Back to the wave page (02-06).
- **Preview as client**: The wave as Oatvane's people see it in the portal (04-04).
- **Share with client**: The sheet that says which parts of the wave the client can see (04-01).
- **The steps (USPs to Scripts)**: Each opens that step of the strategy (03-01).

## Not shown in this picture

- A draft longer than a USP may be: "Too long: shorten before accepting", and Accept is shut until it is edited.
- A draft that names a USP or a persona by its code: "Has an internal code: edit before accepting".
- The USPs changed after the drafts were written: "The USPs changed after this was written", with Ask again.
- The section approved by the client: "The client approved this. Change it by hand if you need to." and the drafts cannot be accepted.
- The AI could not write: a line says why (the service did not answer, it is busy, the answer could not be used), with Close.

Read from: apps/main/src/modules/strategy/components/AiDraftBox.vue, strategy/components/AiDraftCard.vue, strategy/components/UspsStep.vue, strategy/composables/useAiDrafts.ts, core/i18n/locales/en/app.json (app.strategy.ai), apps/api/app/Modules/Ai/Drafting/AiDecisions.php, apps/api/app/Modules/Ai/Drafting/UspDrafts.php. The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
