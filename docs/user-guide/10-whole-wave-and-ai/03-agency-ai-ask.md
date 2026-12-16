# Asking the AI for drafts

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member asks the AI and accepts or throws away its drafts. Only an admin or a manager sees how much of the month's AI budget is used. An editor never sees the strategy.

**What it is for.** Before anything goes to the AI service, this box says what will be sent and what never is, and how much of the month's AI budget is used. Nothing is sent until "Ask" is pressed.

**How to get there.** USPs (03-01) → AI draft. The matrix, the concepts and the scripts have the same button, and the same box with a list of their own.

**In this picture.** The box of the USPs, as it opens. Two drafts of USPs are still waiting from an earlier question, so it says they will be replaced. The last line says how much Catalyst has used of its AI budget this month, against the $50.00 per agency that Pat set (10-12).

**The usual order.** Read what is sent; pick a PDF of the brand if there is one worth reading; then Ask.

![Asking the AI for drafts](03-agency-ai-ask.png)

## The numbers

1. **A PDF to read (optional)**: Picks one of the brand's PDFs for the AI to read as well. Only USPs offer this. Next: A list of the brand's PDFs opens; the one picked goes to the AI service with the question.
2. **Upload a PDF**: Uploads a PDF from the computer and picks it. It is also kept with the brand's files. Next: The upload shows its progress; then the file is picked in the field beside it.
3. **Cancel**: Closes the box. Nothing is sent and nothing is spent. Next: The page is as before.
4. **Ask**: Sends the question to the AI service, with what the list says. Next: The box closes and the drafts box says it is waiting (10-04); the drafts follow in a minute or so.

## Not shown in this picture

- No limit set by the platform team: "No spending limit is set yet, so no draft can be asked for. The platform team sets it." and Ask is shut.
- The month's budget used up: "This month's AI budget is used up. You can keep working by hand." with the date it starts again.
- Most of the budget used: "Most of this month's AI budget is used." under the list.
- A staff member: no line "Used this month".
- The section approved by the client: "The client approved this. Change it by hand if you need to." and Ask is shut.
- For a script and a translation the box also asks for the concept, the length or who speaks, and the product's name (10-08 to 10-10).

Opened in the run, to check that they still open, and closed again: 1.

Read from: apps/main/src/modules/strategy/components/AiAskDialog.vue, strategy/components/AiAskButton.vue, strategy/components/AiProductField.vue, strategy/aiLogic.ts, core/i18n/locales/en/app.json (app.strategy.ai.ask, app.strategy.ai.why), apps/api/app/Modules/Ai/Http/Controllers/AiDraftController.php. The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
