# PL-9.1 Stage 2: break-reverts (the screens, rulings R1 and R2, the limits page)

**Date:** 2026-12-14. **Branch:** `pl`. Each gate was broken in the working folder against a committed state, the named test file or folder was run, the file was restored with
`git checkout -- <file>`, and `git status --short` was empty after every single one. The breaks were made and undone by one script, not with the file tools
(listed as a deviation in `pl-9-1-screens-review.md`). The API's tests ran on SQLite in memory; the web apps' with Vitest.

**50 gates, 50 red.** Test names are cut where the test runner cuts them.

## One weak test was found

**X4 stayed green in the first round.** The translation command must not read an answer that was refused or cut off. The test's refused answer was empty and its cut answer was not
readable, so they were left out for another reason. Since `08d2fa69` both hold a whole, readable translation, and the break goes red. The product was right before.

R1 ends with an error inside one test (the field it looks for is gone) and a failed assertion in another; both count as red.

## No gate of its own

**The dead branch in `ScriptBrief.vue` (Q11)** was removed with its text in 24 locales. There is nothing to break: the API's side of it has its gate in `pl-9-1-break-reverts.md`.

## Not broken one by one

The browser specs (`pl91-drafts`, `pl91-limits`) and the walk scripts. The refusal sentences are pinned by a test per code, not by a break each.

## The existing USPs (R1)

| No. | Gate                                             | File                           | Broken to                                                                   | Red | One test that went red  |
| --- | ------------------------------------------------ | ------------------------------ | --------------------------------------------------------------------------- | --- | ----------------------- |
| R1  | The existing USPs are sent (R1)                  | `Ai/Drafting/UspDrafts.php`    | the line deleted                                                            | 2   | the… ErrorException     |
| R2  | Existing USPs alone are not enough to write from | `Ai/Drafting/UspDrafts.php`    | `&& $usps->isEmpty()` added: existing USPs count as something to write from | 1   | a brand with a name an… |
| R3  | The fields list names the USPs (R1)              | `Ai/Drafting/SentFields.php`   | the four USP names taken off the list                                       | 10  | what is set aside by a… |
| R4  | The model is told not to repeat them             | `Ai/Drafting/Instructions.php` | the line or condition deleted                                               | 2   | the USPs the wave al…   |

## A draft that is too long (R2)

| No. | Gate                                                       | File                                | Broken to                                  | Red | One test that went red  |
| --- | ---------------------------------------------------------- | ----------------------------------- | ------------------------------------------ | --- | ----------------------- |
| T1  | A draft that is too long is refused when accepted (R2)     | `Ai/Services/AiDecisions.php`       | `false`                                    | 7   | a line or a reason…     |
| T2  | A too long draft is marked                                 | `Ai/Http/Resources/AiPresenter.php` | `[],`                                      | 7   | a line or a reason…     |
| T3  | Lengths are counted in characters, not bytes               | `Ai/Models/AiDraft.php`             | `strlen(`                                  | 5   | one text that is too l… |
| T4  | What a person types into a draft must fit                  | `Ai/Services/AiDecisions.php`       | `->validated($after, array_keys($before))` | 5   | a person changes a dra… |
| T5  | One field can be shortened while another is still too long | `Ai/Services/AiDecisions.php`       | `->validated($after)`                      | 1   | two texts too long are… |
| T6  | An answer broken as a whole still fails                    | `Ai/Drafting/UspDrafts.php`         | `'Untitled'`                               | 1   | a bad answer saves not… |

## Empty cells only

| No. | Gate                                                           | File                                        | Broken to                                            | Red | One test that went red |
| --- | -------------------------------------------------------------- | ------------------------------------------- | ---------------------------------------------------- | --- | ---------------------- |
| E1  | A filled cell is never asked for, an accepted AI text included | `Ai/Drafting/MatrixDrafts.php`              | cells with an accepted AI text left out of "written" | 1   | a draft is only for…   |
| E2  | A cell filled since the draft is refused when accepted         | `Ai/Drafting/MatrixDrafts.php`              | `if (false) {`                                       | 1   | a cell a person wro…   |
| E3  | A draft whose cell was filled is not shown                     | `Ai/Http/Controllers/AiDraftController.php` | the line or condition deleted                        | 1   | a cell a person wro…   |

## "Changed since", amounts, the flag

| No. | Gate                                          | File                                        | Broken to                                                   | Red | One test that went red  |
| --- | --------------------------------------------- | ------------------------------------------- | ----------------------------------------------------------- | --- | ----------------------- |
| C1  | Accepting one of a set is not "changed since" | `Ai/Http/Controllers/AiDraftController.php` | `[]`                                                        | 1   | the page says when the… |
| C2  | A change by a person is                       | `Ai/Http/Controllers/AiDraftController.php` | `false && $drafts->first()?->run->basis_hash !==`           | 2   | a USP or a persona…     |
| S1  | Staff get no amounts                          | `Ai/Http/Resources/AiPresenter.php`         | `AiMoney::toCents($overview['agency_used'])`                | 1   | from four fifths on th… |
| F1  | A creator is told the flag is off             | `Identity/Http/Resources/UserResource.php`  | `'ai' => AiEnabled::active()`                               | 1   | /me says `ai` to agen…  |
| F2  | A platform admin is told the flag             | `Identity/Http/Resources/UserResource.php`  | `'ai' => $this->isAgencySide($user) && AiEnabled::active()` | 1   | /me says `ai` to agen…  |

## The translation command and the walk data

| No. | Gate                                       | File                                    | Broken to                              | Red | One test that went red |
| --- | ------------------------------------------ | --------------------------------------- | -------------------------------------- | --- | ---------------------- |
| X1  | The translation command refuses production | `Ai/Console/TranslateSampleScripts.php` | `false`                                | 1   | it does…               |
| X2  | It never writes over a file                | `Ai/Console/TranslateSampleScripts.php` | the line or condition deleted          | 1   | nothing…               |
| X3  | An answer that lacks a line is left out    | `Ai/Console/TranslateSampleScripts.php` | the line or condition deleted          | 1   | a langua…              |
| X4  | A refused or cut answer is not read        | `Ai/Console/TranslateSampleScripts.php` | `$scripts = self::read($answer->text)` | 2   | a langua…              |
| W1  | The walk data refuse production            | `seeders/Pl91WalkSeeder.php`            | `true`                                 | 1   | refuses to run o…      |

## The agency screens

| No. | Gate                                                   | File                                        | Broken to                                    | Red | One test that went red                                                                                         |
| --- | ------------------------------------------------------ | ------------------------------------------- | -------------------------------------------- | --- | -------------------------------------------------------------------------------------------------------------- |
| U1  | Flag off: the USPs page has no node and no request     | `main: strategy/composables/useAiDrafts.ts` | the line or condition deleted                | 2   | USPs: no node, no comment, no request; with the flag on there are (control)                                    |
| U2  | Flag off: the button is not drawn on the USPs page     | `main: strategy/components/UspsStep.vue`    | `const aiItems = computed(() => [1])`        | 1   | USPs: no node, no comment, no request; with the flag on there are (control)                                    |
| U3  | Flag off: the button is not drawn on the matrix page   | `main: strategy/components/MatrixStep.vue`  | `const aiItems = computed(() => [1])`        | 1   | matrix: no node, no comment, no request; with the flag on there are (control)                                  |
| U4  | The run is read again until it ends                    | `main: strategy/composables/useAiDrafts.ts` | the line or condition deleted                | 2   | says what is sent, sends nothing by itself, and shows the run until the drafts are there                       |
| U5  | Every three seconds                                    | `main: strategy/composables/useAiDrafts.ts` | `AI_POLL_MS = 9000`                          | 2   | says what is sent, sends nothing by itself, and shows the run until the drafts are there                       |
| U6  | Leaving the page stops the reading                     | `main: strategy/composables/useAiDrafts.ts` | the line or condition deleted                | 1   | stops reading when the page is left, and when the server says there is nothing (404)                           |
| U7  | One lost answer does not end the waiting               | `main: strategy/composables/useAiDrafts.ts` | `if (true) {`                                | 2   | says what is sent, sends nothing by itself, and shows the run until the drafts are there                       |
| U8  | While a run is going the button is off                 | `main: strategy/components/AiAskButton.vue` | `disabled \|\| !loaded`                      | 1   | says what is sent, sends nothing by itself, and shows the run until the drafts are there                       |
| U9  | The line at the top says that a draft is being written | `main: strategy/components/UspsStep.vue`    | `ai.drafts.value.length > 0`                 | 1   | says what is sent, sends nothing by itself, and shows the run until the drafts are there                       |
| U10 | A too long draft cannot be accepted                    | `main: strategy/components/AiDraftCard.vue` | `props.busy \|\| props.approved`             | 1   | a draft that is too long says so and cannot be accepted, alone or with others, until it was shortened          |
| U11 | Nor together with others                               | `main: strategy/components/AiDraftBox.vue`  | `chosen.length === 0 \|\| ai.approved.value` | 1   | a draft that is too long says so and cannot be accepted, alone or with others, until it was shortened          |
| U12 | A too long field says so before anything is saved      | `main: strategy/components/AiDraftCard.vue` | the line or condition deleted                | 1   | a draft that is too long says so and cannot be accepted, alone or with others, until it was shortened          |
| U13 | "Accepting shows this to the client at once."          | `main: strategy/components/AiDraftBox.vue`  | `v-else-if="false"`                          | 1   | says when accepting is seen by the client at once, when the basis changed, and when the client approved        |
| U14 | The basis changed: a line                              | `main: strategy/components/AiDraftBox.vue`  | `v-if="false"`                               | 1   | says when accepting is seen by the client at once, when the basis changed, and when the client approved        |
| U15 | Ask is off when something is known to stop it          | `main: strategy/components/AiAskDialog.vue` | `loading \|\| uploading`                     | 1   | what is known before asking is said before asking, and Ask is off                                              |
| U16 | Not a PDF is refused before any upload                 | `main: strategy/components/AiAskDialog.vue` | `if (false) {`                               | 1   | a PDF: picked from the brand’s files or uploaded; another type and a too large one are refused before any upl… |
| U17 | A file that is too large is refused before any upload  | `main: strategy/components/AiAskDialog.vue` | `if (false) {`                               | 1   | a PDF: picked from the brand’s files or uploaded; another type and a too large one are refused before any upl… |
| U18 | Several are thrown away only after a question          | `main: strategy/components/AiDraftBox.vue`  | `@click="throwChosen"`                       | 1   | several together: accepted in one press, thrown away after a question                                          |
| U19 | An old failure is not shown again                      | `main: strategy/aiLogic.ts`                 | `return true`                                | 1   | an old failure, and one our rules refused at once for somebody else, are not shown again                       |

## The admin page

| No. | Gate                                                                 | File                                              | Broken to                                                                                  | Red | One test that went red                                                                                         |
| --- | -------------------------------------------------------------------- | ------------------------------------------------- | ------------------------------------------------------------------------------------------ | --- | -------------------------------------------------------------------------------------------------------------- |
| A1  | The menu entry only with the flag                                    | `admin: core/layouts/AdminLayout.vue`             | `e.feature === undefined \|\| true,`                                                       | 1   | draws "AI limits" only while features.ai is on; off, the menu has the same nodes as before                     |
| A2  | "No AI run is possible until a limit is set"                         | `admin: modules/ai-limits/pages/AiLimitsPage.vue` | `v-if="false"`                                                                             | 2   | names only what is missing; an agency with an amount of its own does not need the default                      |
| A3  | A reason of at least ten characters                                  | `admin: modules/ai-limits/pages/AiLimitsPage.vue` | `x === null`                                                                               | 4   | agencies: own amount or the default, what was used; an own amount can be changed and taken away, with a reaso… |
| A4  | The plan's figures are only an example: an empty field saves nothing | `admin: modules/ai-limits/pages/AiLimitsPage.vue` | `(true && (`                                                                               | 3   | sets agency_default: an example in the empty field, a real amount and a reason to send                         |
| A5  | The figures are never filled in                                      | `admin: modules/ai-limits/pages/AiLimitsPage.vue` | `typed.value = now === null ? '250' : toTyped(now)`                                        | 3   | sets agency_default: an example in the empty field, a real amount and a reason to send                         |
| A6  | An amount is read digit by digit                                     | `admin: modules/ai-limits/amount.ts`              | `if (m === null) return null return Math.floor(parseFloat(typed.replace(',', '.')) * 100)` | 1   | reads what a person types, digit by digit                                                                      |
| A7  | Flag off (404): one sentence, no form                                | `admin: modules/ai-limits/pages/AiLimitsPage.vue` | `'failed'`                                                                                 | 1   | with the flag off (404) there is one sentence and no form; another failure reads as a failure                  |

## The texts

| No. | Gate                                                         | File                                  | Broken to                     | Red | One test that went red                                     |
| --- | ------------------------------------------------------------ | ------------------------------------- | ----------------------------- | --- | ---------------------------------------------------------- |
| L1  | Every locale has every AI text (one key taken out of Slovak) | `main: core/i18n/locales/sk/app.json` | the line or condition deleted | 1   | sk: the same keys, every one a text, the same placeholders |

## Addendum, 2026-12-14: the fixes of Pedram's walk (F1 to F8, F10)

Commits `0b22e812`, `8786e572`, `5ff93d4b`. Each gate was broken in the working folder by one script, its test file run (Vitest, or Pest on SQLite), the file restored with `git checkout`, and `git status --short` was
empty after every one. F4 is a check in a browser spec (`pl8-agency.spec.ts`): green as it is (8 passed), red with the break. **28 gates, 28 red.**

| No. | Gate                                                                   | File                                       | Broken to                                        | Red | One test that went red                                                 |
| --- | ---------------------------------------------------------------------- | ------------------------------------------ | ------------------------------------------------ | --- | ---------------------------------------------------------------------- |
| F1a | An editor on a creator page goes to My jobs                            | `core/router/guards.ts`                    | the editor's line deleted                        | 2   | requireCreatorPages (PL-9.1 walk fix F1) > sends an editor to My jobs  |
| F1b | Any other agency person on a creator page goes home                    | `core/router/guards.ts`                    | `false`                                          | 3   | requireCreatorPages (PL-9.1 walk fix F1) > sends a agency_admin to the |
| F1c | Every creator page carries the guard                                   | `creators/routes.ts`                       | taken off the dashboard, as before the fix       | 1   | creator-shell routes — requireAuth registration (AH-056, C3) > every c |
| F1d | Sign-in drops an address that is not the editor's                      | `auth/pages/SignInPage.vue`                | the condition deleted                            | 1   | SignInPage > an editor with ?redirect=/brands goes to / (walk fix F1:  |
| F1e | So does sign-in with a code                                            | `auth/pages/VerifyTotpPage.vue`            | the condition deleted                            | 1   | VerifyTotpPage > an editor: somebody else's agency page in ?redirect i |
| F1f | Only an editor's address is dropped                                    | `auth/internal/leftoverAddress.ts`         | every role's address is dropped                  | 3   | isNotForThisEditor (PL-9.1 walk fix F1) > keeps every address for role |
| F2  | "(no name yet)" in every language                                      | `core/i18n/locales/sk/app.json`            | the Slovak text given the walk's "/name/"        | 1   | PL-9.1 walk F2: a batch with no name in "Preview as client", in every  |
| F3a | No empty comments block for the editor                                 | `editing/pages/EditorRevisionPage.vue`     | `true`                                           | 1   | EditorRevisionPage > F3 (2026-12-14): no comment on this version, no e |
| F3b | The title says "Your comments" when all are the editor's               | `editing/pages/EditorRevisionPage.vue`     | the title deleted                                | 1   | EditorRevisionPage > F3 (2026-12-14): no comment on this version, no e |
| F3c | It does not when the reviewer wrote one                                | `editing/pages/EditorRevisionPage.vue`     | one of their own is enough                       | 1   | EditorRevisionPage > F3 (2026-12-14): no comment on this version, no e |
| F4  | "Send again" stands inside the batch card, 8 px or more from its edges | `editing/components/ClientBatchesRail.vue` | the border taken off the card, as before the fix | 1   | R.6.5 c and d: the Deliverables card offers "Send again"… (browser)    |
| F5a | At most three "Also waiting" lines                                     | `editing/progress/ProgressNextBar.vue`     | 30                                               | 1   | WaveProgressPage > the Next bar > R.X.17: everything else stands below |
| F5b | "+ N more" opens the rest                                              | `editing/progress/ProgressNextBar.vue`     | the line deleted                                 | 1   | WaveProgressPage > the Next bar > R.X.17: everything else stands below |
| F6a | A draft with a code is refused when accepted                           | `Ai/Services/AiDecisions.php`              | `false`                                          | 4   | it a line or a reason…                                                 |
| F6b | It is marked                                                           | `Ai/Http/Resources/AiPresenter.php`        | `[]`                                             | 6   | it a line or a reason…                                                 |
| F6c | The mark "U2" itself is found                                          | `Ai/Drafting/InternalCodes.php`            | another letter                                   | 7   | it a line or a reason…                                                 |
| F6d | "USP 2" and "persona #1" are found                                     | `Ai/Drafting/InternalCodes.php`            | another word                                     | 3   | it a line or a reason…                                                 |
| F6e | "the second USP" is found                                              | `Ai/Drafting/InternalCodes.php`            | two words taken off the list                     | 2   | it a line or a reason…                                                 |
| F6f | A product really called "P2" is the brand's own                        | `Ai/Models/AiDraft.php`                    | `[]`                                             | 1   | it a code that stands…                                                 |
| F6g | Our own marks in the data are not the brand's words                    | `Ai/Drafting/InternalCodes.php`            | `false`                                          | 2   | it a line or a reason…                                                 |
| F6h | The model is told to write titles                                      | `Ai/Drafting/Instructions.php`             | part of the rule deleted                         | 1   | it our instructions are…                                               |
| F6i | A persona's code is not sent                                           | `Ai/Drafting/SentFields.php`               | the code put back on the list                    | 2   | it the lists of fields…                                                |
| F6j | `checks` goes with the text after 90 days                              | `Ai/Console/PruneAiTexts.php`              | the column left standing                         | 1   | it the clean-up deletes draf…                                          |
| F6k | The screen does not let it be accepted                                 | `strategy/components/AiDraftCard.vue`      | the condition deleted                            | 1   | deciding > F6: a draft with an internal code says so and cannot be acc |
| F6l | Nor together with others                                               | `strategy/components/AiDraftBox.vue`       | `false`                                          | 1   | deciding > F6: a draft with an internal code says so and cannot be acc |
| F7a | A draft stands in the cell of its persona and USP                      | `strategy/components/AiDraftMatrix.vue`    | the two swapped                                  | 2   | the matrix > F7: the drafts stand where their cells are, and say what  |
| F7b | Every cell is there, also one without a draft                          | `strategy/components/AiDraftMatrix.vue`    | only cells with a draft                          | 1   | the matrix > F7: the drafts stand where their cells are, and say what  |
| F8  | One "AI draft" button while the offer is shown                         | `strategy/components/MatrixStep.vue`       | the condition deleted                            | 1   | the matrix > offers to begin while nothing is filled, and not when som |

- **F2 has no fault behind it.** The walk's "|name|" could not be brought about, so there was nothing to fix; the test pins the sentence in 24 languages and was green before and after.
- **F1 was also red before the fix:** the new browser test (`pl71-editor.spec.ts`) failed on the old code (1 failed, 5 not run) and passes now (9 passed).
- **F6h** is the pinned fingerprint of the instructions: it goes red on any change of them, not only on this one.
- **F10 (the walk's scripts, not in the repository)** has no automated test. It was proven on a copy with an invented value (`pl-9-1-screens-review.md`, addendum). The opposite was shown too: the same search finds the
  value where it does stand, in `ai.key`.
