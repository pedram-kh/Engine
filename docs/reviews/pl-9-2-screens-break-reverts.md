# PL-9.2 Stage 2: break-reverts (rulings D1 and D2, then the screens)

**Date:** 2026-12-14. **Branch:** `pl`. Each gate was broken with the edit tool in the working folder against a committed state, the named test files were run, the file was restored with `git checkout -- <file>`, and
`git status --short` was empty after every single one.

## The backend: rulings D1 and D2

Each one ran on SQLite in memory AND on PostgreSQL 16 (`pl92_test` in the throwaway container `pl92-pg16`), with the same number of red tests on both.

| No. | Gate                                                                       | File                                | Broken to                                | Red | One test that went red |
| --- | -------------------------------------------------------------------------- | ----------------------------------- | ---------------------------------------- | --- | ---------------------- |
| S1  | D1: the script's own texts go along                                        | `Ai/Drafting/ScriptDrafts.php`      | Nothing of the script is sent            | 4   | a script that exist…   |
| S2  | D1: each empty line between written ones is asked for                      | `Ai/Drafting/ScriptDrafts.php`      | No gap is found                          | 3   | ruling D1: with som…   |
| S3  | D1: as many lines in the answer as there are gaps                          | `Ai/Drafting/ScriptDrafts.php`      | The number is not checked                | 1   | ruling D1: the wron…   |
| S4  | D1: a gap somebody filled since is named and refused                       | `Ai/Drafting/ScriptDrafts.php`      | Every line is taken as free              | 1   | ruling D1: a gap so…   |
| S5  | D1: a text goes to its own line, also when the order changed               | `Ai/Drafting/ScriptDrafts.php`      | The last line takes it                   | 1   | ruling D1: with som…   |
| S6  | D1: the call-to-action mark a person set on an empty line stays            | `Ai/Drafting/ScriptDrafts.php`      | The draft's own answer wins              | 1   | ruling D1: with som…   |
| S7  | D1: the page says when a text that was sent changed since                  | `Ai/Drafting/ScriptDrafts.php`      | The script's texts are not compared      | 1   | the page says that…    |
| S8  | A LINE a person changed in the draft is theirs when it is accepted         | `Ai/Drafting/ScriptDrafts.php`      | It keeps the mark of the AI              | 2   | a draft is edited w…   |
| S9  | A HOOK a person changed in the draft is theirs when it is accepted         | `Ai/Drafting/ScriptDrafts.php`      | It keeps the mark of the AI              | 1   | a text a person cha…   |
| S10 | D1: a text with no English is sent in the market's language                | `Ai/Drafting/ScriptDrafts.php`      | Only English is looked at                | 1   | ruling D1: English…    |
| S11 | An edited field keeps its place in the draft (a fault of Stage 1)          | `Ai/Services/AiDecisions.php`       | It moves to the front                    | 1   | a text a person cha…   |
| S12 | The draft remembers which fields a person changed                          | `Ai/Services/AiDecisions.php`       | It remembers none                        | 3   | a draft is edited w…   |
| T1  | D2: AI text is translated again only when the person asks for it           | `Ai/Drafting/TranslationDrafts.php` | It is always asked for                   | 2   | every English…         |
| T2  | D2: a text a person wrote or edited is never offered                       | `Ai/Drafting/TranslationDrafts.php` | Every text is offered                    | 6   | ruling D2: "tr…        |
| T3  | D2: a text a person edited meanwhile is not replaced                       | `Ai/Drafting/TranslationDrafts.php` | The mark is not looked at when accepting | 2   | ruling D2: a t…        |
| T4  | D2: a draft replaces only the AI text it was asked for                     | `Ai/Drafting/TranslationDrafts.php` | Any AI text may be replaced              | 1   | ruling D2: wit…        |
| T5  | D2: a translated LINE a person changed in the draft is never offered again | `Ai/Drafting/TranslationDrafts.php` | It keeps the mark of the AI              | 1   | ruling D2: a t…        |
| T6  | D2: a translated HOOK a person changed in the draft is never offered again | `Ai/Drafting/TranslationDrafts.php` | It keeps the mark of the AI              | 1   | ruling D2: a t…        |
| P1  | The mark on a script's text is not given with `ai_enabled` off             | `Strategy/.../ScriptPresenter.php`  | The switch is not asked                  | 1   | the agency reads wh…   |
| P2  | The mark on a concept is not given with `ai_enabled` off                   | `Strategy/.../ConceptPresenter.php` | The switch is not asked                  | 1   | the agency is told…    |
| P3  | D2: the job knows that it translates again                                 | `Ai/Services/AiRuns.php`            | The word is not passed on                | 4   | (by an error)          |
| P4  | D1: B-roll is not sent                                                     | `Ai/Drafting/ScriptDrafts.php`      | The first B-roll is glued to the picture | 1   | a script draft: the…   |
| P5  | What may be sent is a list that a test keeps a second time by hand         | `Ai/Drafting/SentFields.php`        | One more field on the list               | 1   | the lists of fields…   |

**S10 stayed green in the first round**: no test had a text without English. The test was added in `69fc4567`; the product was right before.

## The screens

Each gate was broken by a script (one exact text replaced, refused when it did not occur exactly once), then `AiConcepts.spec.ts`, `AiScripts.spec.ts` and `AiDrafts.spec.ts` ran in a clean shell, then the file was
restored with `git checkout -- <file>` and `git status --short` was empty. All 32 are red. Paths are under `apps/main/src/modules/strategy/`. The counts are those of the round named in the last column: A against
`59ee1981`, B against `9b8afb21`, C against `927bf99b`.

| No. | Gate                                                               | File                                | Broken to                                | Red | Round |
| --- | ------------------------------------------------------------------ | ----------------------------------- | ---------------------------------------- | --- | ----- |
| F1  | Scripts page: nothing with `ai_enabled` off                        | `composables/useAiDrafts.ts`        | Only `creators_scripts` is asked         | 2   | A     |
| F2  | Scripts page: nothing with `creators_scripts_enabled` off          | `composables/useAiDrafts.ts`        | Only `ai` is asked                       | 1   | A     |
| F3  | Concepts page: not even a comment in the page with the flag off    | `components/ConceptsStep.vue`       | A `v-if` in place of the list            | 1   | C     |
| F4  | No request with `ai_enabled` off                                   | `composables/useAiDrafts.ts`        | The switch is not asked                  | 3   | A     |
| F5  | The small mark stands only on a concept from a draft               | `components/ConceptCard.vue`        | Every concept has it                     | 1   | A     |
| F6  | "Place taken" stops the accepting                                  | `components/AiCardShell.vue`        | It does not                              | 1   | A     |
| F7  | "Too long" stops the accepting                                     | `components/AiCardShell.vue`        | It does not                              | 1   | A     |
| F8  | An internal code stops the accepting                               | `components/AiCardShell.vue`        | It does not                              | 1   | A     |
| F9  | D6: "a number is missing" does NOT stop the accepting              | `components/AiCardShell.vue`        | It does                                  | 1   | A     |
| F10 | D4: who speaks must be said                                        | `components/AiAskDialog.vue`        | Not required                             | 1   | A     |
| F11 | A script needs a concept                                           | `components/AiAskDialog.vue`        | Not required                             | 2   | A     |
| F12 | D4: the last pick is suggested within the visit                    | `components/AiScriptSection.vue`    | Not remembered                           | 1   | A     |
| F13 | D4: the pick is stored nowhere                                     | `components/AiScriptSection.vue`    | Also written to the browser's storage    | 1   | A     |
| F14 | D4: the pick of one creator is never suggested for another         | `components/AiScriptSection.vue`    | The first pick of the visit is suggested | 1   | B     |
| F15 | D2: "Translate again" says so to the server                        | `components/AiAskDialog.vue`        | The word is not sent                     | 1   | A     |
| F16 | D1: the dialog says that the script's own texts are sent           | `components/AiAskDialog.vue`        | Not said                                 | 1   | A     |
| F17 | D4: the dialog lists the word about the creator among what is sent | `components/AiAskDialog.vue`        | Not listed                               | 1   | B     |
| F18 | What is being typed is saved before asking                         | `components/AiScriptSection.vue`    | Asked without saving                     | 1   | B     |
| F19 | A place taken while accepting: the script is read again            | `components/AiDraftBox.vue`         | Not read again                           | 1   | A     |
| F20 | A place taken is said once                                         | `components/AiDraftBox.vue`         | Said twice                               | 1   | A     |
| F21 | The mark on a text goes when a person changes it                   | `scriptDraftLogic.ts`               | It stays                                 | 1   | B     |
| F22 | "Not a Draft" is said once                                         | `components/AiScriptSection.vue`    | Said twice                               | 1   | A     |
| F23 | A weak language is said before asking                              | `components/AiAskDialog.vue`        | Not said                                 | 1   | B     |
| F24 | A creator with the most scripts: nothing can be asked              | `components/AiNewScript.vue`        | It can                                   | 1   | A     |
| F25 | The product follows the picked concept                             | `components/AiAskDialog.vue`        | Always the page's                        | 1   | A     |
| F26 | D2: the draft says that it replaces an AI text                     | `components/AiTranslationDraft.vue` | Not said                                 | 1   | A     |
| F27 | A sentence stands only on the field it concerns                    | `components/AiTranslationDraft.vue` | On every field                           | 1   | A     |
| F28 | An English-only script reads no translation                        | `components/AiScriptSection.vue`    | It reads one for English                 | 1   | B     |
| F29 | The list of creators has no AI button with the flags off           | `components/ScriptsRail.vue`        | It has                                   | 2   | C     |
| F30 | The address `?draft=` opens nothing with the flags off             | `components/ScriptsStep.vue`        | It opens the panel                       | 2   | B     |
| F31 | "Leave out" empties the place in the draft                         | `components/AiScriptDraft.vue`      | Nothing is sent                          | 1   | B     |
| F32 | The new script opens after accepting                               | `components/AiNewScript.vue`        | It does not                              | 1   | B     |

**Five stayed green in the first round, so five things were not held by a test.** F14, F17 and F18 got their tests in `9b8afb21`. F3 and F29 showed a weakness of the flag-off tests themselves: they compared the page
with itself, so a button or a comment that is always there was in both halves. Since `927bf99b` they also count the comments of the page as it was before this stage, and look for the button by name. The product was right
in all five cases.

**The pages from before, compared once by hand:** the eight changed page components were put back to `0b5ababc` and the node lists written out: concepts 128 nodes, scripts 413 nodes with either flag off, each the same
list as now. (A first comparison was worthless: the old files had not been put in place. It was repeated with a check that they were.)

**Not broken:** the Accept button being off while a decision is on its way (`busy`) and in a section the client approved (`approved`); both come from PL-9.1.
