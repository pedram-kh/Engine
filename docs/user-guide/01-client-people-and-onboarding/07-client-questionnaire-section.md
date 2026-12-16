# The questionnaire: one section

Reader: the client · computer width (1600)

**Who uses it.** Every client person of the brand: the questionnaire is shared, so colleagues answer it together (each answer shows who gave it). The agency reads the answers (01-11) but does not write them.

**What it is for.** The onboarding questionnaire tells the agency about the brand: 35 questions in 8 sections. Each answer is saved by itself as it is typed; nothing is sent to the agency until Submit (01-09).

**How to get there.** Home → "Finish the onboarding questionnaire" → Continue (01-06), or the link in the agency's e-mail "Please answer the questionnaire for Oatvane".

**In this picture.** The Goals section. Vera has answered the goals and the cost per order; Theo Client answered the return on ad spend ("Also answered by Theo Client"); the monthly ad spend is still open. The agency has asked a question on the cost per order (the 1 on its comment icon, 01-08).

**The usual order.** Answer the questions of a section, then press Next at the bottom; the list on the left shows how far each section is. When every section is done, press Check your answers.

![The questionnaire: one section](07-client-questionnaire-section.png)

## The numbers

1. **A section in the list**: Each section of the questionnaire, with how many of its questions are answered (a tick when all are) and who else answered there. Next: That section opens on the right.
2. **A choice**: Picks (or drops) this answer; a question that allows several says "Pick all that apply". The answer is saved at once. Next: The choice turns green with a tick; the line at the top says "Saved".
3. **A number answer**: The answer, typed. It is saved a moment after you stop typing, or when you leave the field. Next: The line at the top says "Saving…", then "Saved". If someone else changed the same answer meanwhile, a box asks which to keep (01-10).
4. **An optional answer**: A question marked Optional may stay empty; the questionnaire can be submitted without it. Next: Saved as you type, as the other answers.
5. **Comments on this question**: The comments on this question, between your team and the agency. The number on the icon is how many threads are open. Next: The comments open under the question (01-08).
6. **Check your answers**: All answers on one page, to check them and submit. Next: The check page opens (01-09).
7. **current**: Says whether the amount picked above is what you spend now or what you plan to spend. Next: Saved with the answer.
8. **Open Team**: The questionnaire is shared with your colleagues; Team lists them and adds one. Next: Team opens (01-12).
9. **Back**: The section before. Next: The section before opens.
10. **Next: Audience**: The next section. On the last section it reads "Check your answers". Next: The next section opens; what you typed is already saved.

## Also on this screen

- **The other sections in the list**: Each opens its section, as the first one does.
- **The other choices**: Each is picked or dropped as the first one; a question with one answer only (Monthly ad spend) swaps to the one pressed.
- **The comment icons of the other questions**: Each opens the comments of its own question, as on the cost per order.
- **planned**: The other half of "This is our": the amount is what you plan to spend.

## Not shown in this picture

- A file question (Brand voice, Access): an Upload button, the files sent with Remove, and an upload that was not finished, which continues when the same file is chosen again.
- People and rows (Your business, Product): a row for each person or product, with "Add another person" or "Add product" and a remove button on each row.
- After submitting: a line at the top says "You have already submitted. Changes you make now are saved and your agency is told."
- Not sent: when the agency has not sent the questionnaire, the page says "There is no questionnaire for you right now." with Back to Home.
- A save that failed: the line at the top says "Not saved yet. We will try again."

Read from: apps/portal/src/pages/QuestionnairePage.vue, questionnaire/Rail.vue, SectionView.vue, QuestionBlock.vue, SaveStatus.vue, definition.ts, useQuestionnaire.ts, inputs/ChoiceInput.vue, inputs/NumberInput.vue, inputs/TextInput.vue, inputs/PeopleInput.vue, inputs/RowsInput.vue, inputs/FilesInput.vue, i18n/locales/en.json, packages/client-view/src/locales/en.json, apps/api/app/Modules/Portal/Questionnaire/QuestionnaireDefinition.php, Services/QuestionnaireService.php, apps/portal/playwright/pl6x1/pl6x1.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
