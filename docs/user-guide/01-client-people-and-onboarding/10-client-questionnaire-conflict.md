# The questionnaire: two people change the same answer

Reader: the client · computer width (1600)

**Who uses it.** Any client person whose answer was changed by a colleague while they were typing it.

**What it is for.** Two people of the brand answered the same question at the same time. Nothing is lost: the box shows both answers and asks which to keep.

**How to get there.** It opens by itself on the questionnaire page (01-07) when the answer being typed was changed by someone else meanwhile.

**In this picture.** Theo Client answered "What has worked best?" a moment before Vera typed her own answer there.

**The usual order.** Read both; keep the better one. To keep parts of both, press Keep mine and add Theo's words to it.

![The questionnaire: two people change the same answer](10-client-questionnaire-conflict.png)

## The numbers

1. **Use theirs**: Keeps the colleague's answer and drops what you typed. Next: The box closes; the question shows the colleague's answer.
2. **Keep mine**: Saves your answer over the colleague's. Next: The box closes; your answer is saved ("Saved").

## Not shown in this picture

- An empty side: where one of the two answers is empty, it reads "(empty)".
- Someone who has left: the name reads "Someone from your team".

Read from: apps/portal/src/questionnaire/ConflictDialog.vue, useQuestionnaire.ts, inputs/TextInput.vue, i18n/locales/en.json, apps/api/app/Modules/Portal/Questionnaire/Services/QuestionnaireService.php (answer), apps/portal/playwright/pl6x1/pl6x1.spec.ts (the conflict test). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
