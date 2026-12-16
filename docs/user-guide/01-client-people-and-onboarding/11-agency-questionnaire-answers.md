# The questionnaire's answers, for the agency

Reader: the agency · computer width (1600) · 4 pictures (a, b, c, d), the numbers continuing

**Who uses it.** Everyone of the agency who sees the brand reads the answers and may comment. "Use as starting USPs" is for admins and managers.

**What it is for.** The client's answers, question by question, with who answered each, the files sent with them, and a comment thread on each question that the client sees (01-08).

**How to get there.** Brands → the brand → Onboarding questionnaire → Open the answers (01-03), or "Questionnaire answers" on the Client files card (01-14).

**In this picture.** 21 of 35 answered, not submitted yet. The brand guidelines came as a PDF; the cost per order has an open thread. Oatvane has no wave yet, so the USPs cannot be used yet.

**The usual order.** Read the answers; ask on a question where something is unclear (its comment icon); once a wave exists, put the USPs into it with "Use as starting USPs".

## Picture a: The top of the page and the first section

![The questionnaire's answers, for the agency, picture a](11a-agency-questionnaire-answers.png)

1. **Back to the brand**: Back to the brand's page. Next: The brand page opens (01-01, 01-03).
2. **Comments on this question**: The comments on this question, shared with the client. The agency may comment and resolve any thread; an admin may remove the text of a client comment. Next: The thread opens under the answer, framed "Visible to the client" (as 01-08).

## Picture b: Goals, with the open thread on the cost per order

![The questionnaire's answers, for the agency, picture b](11b-agency-questionnaire-answers.png)

No numbers in this picture: it shows what the page says here.

## Picture c: Brand voice, with the file sent with an answer

![The questionnaire's answers, for the agency, picture c](11c-agency-questionnaire-answers.png)

3. **Download**: Downloads the file the client sent with this answer. Next: The browser saves or opens it; if it fails, "The file could not be downloaded."

## Picture d: Product, with the USPs to put into a wave

![The questionnaire's answers, for the agency, picture d](11d-agency-questionnaire-answers.png)

4. **Wave**: The wave to put the client's USPs into. Shut while the brand has no wave: "This brand has no waves yet." Next: With a wave chosen, Use as starting USPs can be pressed.
5. **Use as starting USPs**: Adds the client's USPs to the chosen wave's USPs, up to the wave's limit, without replacing any (stage 03). Next: "Added {n}.", or "Added {added}, not added {skipped}: {why}." Who: Agency admins and managers.

## Also on this screen

- **The comment icons of the other questions**: Each opens the thread of its own question.

## Not shown in these pictures

- Audience, Ad history, Proof and rules, and Access are left out of this picture: they look the same, each question with its answer, who gave it and its comment icon.
- Not sent: "The questionnaire has not been sent yet."
- Submitted: "Submitted on {date} by {name}", and "Answers changed since submitting ({date})" after later changes.
- An answer by someone who has left: "A former client contact".

Read from: apps/main/src/modules/brands/pages/BrandQuestionnairePage.vue, packages/client-view/src/components/QuestionThread.vue, CommentThread.vue, apps/main/src/core/i18n/locales/en/app.json, apps/api/app/Modules/Portal/Questionnaire/Http/Controllers/AgencyQuestionnaireController.php, BrandQuestionnairePage.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
