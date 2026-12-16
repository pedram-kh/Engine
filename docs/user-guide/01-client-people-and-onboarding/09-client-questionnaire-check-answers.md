# The questionnaire: check your answers

Reader: the client · computer width (1600) · 2 pictures (a, b), the numbers continuing

**Who uses it.** Every client person of the brand. Any of them may submit for the whole brand.

**What it is for.** All answers on one page, section by section, with what is still missing; and Submit, which tells the agency the questionnaire is done.

**How to get there.** "Check your answers" in the list on the left (01-07), or Next on the last section.

**In this picture.** Your business is complete; Goals needs an answer (the monthly ad spend). 21 of 35 are answered, so the button reads "Submit with answers missing".

**The usual order.** Read through; press Edit on a section to change it; then Submit. Answers can still be changed after submitting: the agency is told.

## Picture a: The top of the page and the first section

![The questionnaire: check your answers, picture a](09a-client-questionnaire-check-answers.png)

1. **Edit**: Goes back to this section to change its answers. Next: The section opens (01-07).
2. **Comments on this question**: The comments of this question, as on the section page. Next: The comments open under the answer (01-08).

## Picture b: A section that needs an answer, and Submit

![The questionnaire: check your answers, picture b](09b-client-questionnaire-check-answers.png)

3. **Submit with answers missing**: Tells the agency the questionnaire is done. With answers missing, the first press only asks: "{n} required questions are still empty. Submit anyway?", with Keep editing; the second press submits. With every answer in, it reads Submit. Next: A thank-you page with "What happens next" and, where the agency saved one, a link to book the kick-off call. The agency's admins and managers are told in the app and by e-mail.

## Also on this screen

- **The list of sections and Open Team**: As on the section pages (01-07); "Check your answers" in the list is this page.
- **Edit on the other sections**: Each opens its own section.
- **The comment icons of the other questions**: Each opens the comments of its question.

## Not shown in these pictures

- Audience, Brand voice, Product, Ad history, Proof and rules, and Access are left out of this picture: they look the same, each with Edit, its questions and answers, and a comment icon on each question.
- The confirm line: after the first press on "Submit with answers missing", the line above it asks "Submit anyway?" and Keep editing appears.
- After submitting: Thanks, with Book kick-off call (when the agency saved a booking link), Go to portal home and Edit my answers.
- A submit that failed: "The questionnaire could not be submitted. Try again."

Read from: apps/portal/src/questionnaire/ReviewView.vue, ThanksView.vue, answeredBy.ts, pages/QuestionnairePage.vue, i18n/locales/en.json, apps/api/app/Modules/Portal/Questionnaire/Services/QuestionnaireService.php (submit), QuestionnaireNotifier.php. The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
